<?php
/**
 * АКВАМЕН - VK Callback API Handler
 * Финальная версия с полной защитой
 */

// Буферизация ВСЕГО вывода для гарантии чистого "ok"
ob_start();

// Логирование ошибок в файл (БЕЗ вывода в браузер)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_errors.log');

// Подключаем файлы
require_once 'config.php';
require_once 'database.php';
require_once 'vk_api.php';
require_once 'ai.php';

// Получаем данные от VK
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Проверка на пустой запрос
if (empty($data) || !is_array($data)) {
    Database::log('error_empty_request', array('input' => substr($input, 0, 200)));
    ob_end_clean();
    http_response_code(400);
    exit('Bad Request');
}

// ========== ЗАЩИТА ОТ ДУБЛЕЙ СОБЫТИЙ ==========
if (isset($data['event_id'])) {
    $event_id = $data['event_id'];

    if (Database::isEventProcessed($event_id)) {
        Database::log('duplicate_event_blocked', array(
            'event_id' => $event_id,
            'type' => isset($data['type']) ? $data['type'] : 'unknown'
        ));
        ob_end_clean();
        exit('ok');
    }

    Database::markEventProcessed($event_id);
}

// Логируем входящий запрос
Database::log('incoming', array(
    'type' => isset($data['type']) ? $data['type'] : 'unknown',
    'event_id' => isset($data['event_id']) ? $data['event_id'] : 'no_event_id',
    'from_id' => isset($data['object']['from_id']) ? $data['object']['from_id'] : null
));

// Проверка секретного ключа
if (VK_SECRET && isset($data['secret']) && $data['secret'] !== VK_SECRET) {
    Database::log('security_error', 'Invalid secret key');
    ob_end_clean();
    http_response_code(403);
    exit('Forbidden');
}

// Подтверждение сервера
if ($data['type'] === 'confirmation') {
    if ($data['group_id'] == VK_GROUP_ID) {
        Database::log('confirmation_sent', array('group_id' => $data['group_id']));
        ob_end_clean();
        exit(VK_CONFIRMATION);
    }
}

// Создаем экземпляр VK API
$vk = new VK_API();

// ========== ОБРАБОТКА СООБЩЕНИЙ В БЕСЕДАХ ==========
if ($data['type'] === 'message_new') {
    $message = $data['object']['message'];
    $peer_id = $message['peer_id'];
    $from_id = $message['from_id'];
    $text = trim($message['text']);
    $message_id = $message['id'];

    if (Database::isMessageProcessed($message_id, 'message', $peer_id)) {
        Database::log('duplicate_message_blocked', array(
            'message_id' => $message_id,
            'peer_id' => $peer_id,
            'from_id' => $from_id
        ));
        ob_end_clean();
        exit('ok');
    }

    Database::markMessageProcessed($message_id, 'message', $peer_id);

    if ($from_id < 0) {
        Database::log('ignored_group_message', array('from_id' => $from_id));
        ob_end_clean();
        exit('ok');
    }

    if (Database::isBlacklisted($from_id)) {
        Database::log('blacklist_attempt', array('user_id' => $from_id, 'message' => $text));
        ob_end_clean();
        exit('ok');
    }

    Database::incrementMessages($from_id);

    // Команды для админа
    if ($from_id == ADMIN_VK_ID) {
        if (mb_strtolower($text) === 'статистика' || mb_strtolower($text) === 'stats') {
            $stats = Database::getDetailedStats();
            $response = "📊 СТАТИСТИКА АКВАМЕНА:\n\n";
            $response .= "👥 Пользователей: {$stats['total_users']}\n";
            $response .= "💬 Вопросов: {$stats['total_questions']}\n";
            $response .= "⚠️ Предупреждений: {$stats['total_warnings']}\n";
            $response .= "🚫 В ЧС: {$stats['blacklist_count']}\n";
            $response .= "✅ В БС: {$stats['whitelist_count']}\n";
            $response .= "⚡ Подозрительных: {$stats['unreviewed_suspicious']}\n";
            $response .= "📚 База знаний: {$stats['knowledge_count']}\n";
            $response .= "💾 Кеш: {$stats['cache_size']}\n";
            $response .= "\n🛡️ Защита от дублей:\n";
            $response .= "События: {$stats['processed']['total_events']}\n";
            $response .= "Сообщения: {$stats['processed']['total_messages']}\n";

            $vk->sendMessage($peer_id, $response);
            ob_end_clean();
            exit('ok');
        }
    }

    // Команда очистки памяти
    if (mb_strtolower($text) === 'забудь' || mb_strtolower($text) === 'очисти память' || mb_strtolower($text) === 'аквамен забудь') {
        $response = AI::clearContextCommand($peer_id);
        $vk->sendMessage($peer_id, $response);
        ob_end_clean();
        exit('ok');
    }

    // Проверка на мат
    if (AI::hasMat($text)) {
        $warnings = Database::addWarning($from_id, 'Мат в сообщении');

        Database::log('mat_detected', array(
            'user_id' => $from_id,
            'peer_id' => $peer_id,
            'message' => $text,
            'warnings' => $warnings
        ));

        Database::addSuspicious($from_id, 'mat', array('message' => $text), 'medium');
        $vk->deleteMessage($message_id, $peer_id);

        if ($warnings >= MAX_WARNINGS) {
            $user_info = $vk->getUser($from_id);
            $name = $user_info ? $user_info['first_name'] : 'Пользователь';

            Database::addToBlacklist($from_id, "Превышен лимит предупреждений ({$warnings})");

            if ($peer_id > 2000000000) {
                $chat_id = $peer_id - 2000000000;
                $vk->kickUser($chat_id, $from_id);
            }

            $vk->sendMessage($peer_id, "⛔ {$name} забанен за мат! ({$warnings} предупреждений)\nДобавлен в черный список.");

            Database::resetWarnings($from_id);

            Database::log('user_banned', array(
                'user_id' => $from_id,
                'peer_id' => $peer_id,
                'warnings' => $warnings,
                'reason' => 'mat'
            ));

        } else {
            $remaining = MAX_WARNINGS - $warnings;
            $vk->sendMessage($peer_id, 
                "⚠️ [id{$from_id}|Не матерись]! Предупреждение {$warnings}/" . MAX_WARNINGS . 
                "\nОсталось до бана: {$remaining}"
            );
        }

        ob_end_clean();
        exit('ok');
    }

    // Проверка на спам
    $user = Database::getUser($from_id);
    if ($user && isset($user['last_activity'])) {
        $time_diff = time() - $user['last_activity'];
        if ($time_diff < 2) {
            Database::addSuspicious($from_id, 'spam', array(
                'time_diff' => $time_diff,
                'message' => $text
            ), 'low');
        }
    }

    // Проверяем reply
    $isReply = false;
    if (isset($message['reply_message'])) {
        if ($message['reply_message']['from_id'] == -VK_GROUP_ID) {
            $isReply = true;
        }
    }

    // Проверяем упоминание
    $isMention = (preg_match('/$$club' . VK_GROUP_ID . '\|.*?$$/', $text) === 1);

    // Определяем тон пользователя
    $tone = AI::detectTone($text);
    Database::addToneHistory($from_id, $tone);

    // Проверяем нужно ли отвечать
    if (AI::shouldRespond($text, $isReply, $isMention)) {

        Database::incrementQuestions($from_id);

        if (Database::isWhitelisted($from_id)) {
            Database::changeReputation($from_id, 1);
        }

        Database::log('bot_triggered', array(
            'user_id' => $from_id,
            'peer_id' => $peer_id,
            'message' => $text,
            'is_reply' => $isReply,
            'is_mention' => $isMention,
            'tone' => $tone,
            'relevance' => calculateRelevance($text)
        ));

        Database::setContextType($peer_id, 'chat');

        $ai_response = AI::getResponse($text, $peer_id, $from_id, $tone);

        $vk->sendMessage($peer_id, $ai_response, null, $isReply ? $message_id : null);

        if (hasCriticalWord($text)) {
            AI::notifyAdmin("🚨 КРИТИЧЕСКАЯ СИТУАЦИЯ!\n\nПользователь: [id{$from_id}|{$from_id}]\nСообщение: {$text}\n\nМой ответ: {$ai_response}");
        }

        Database::log('bot_response', array(
            'user_id' => $from_id,
            'peer_id' => $peer_id,
            'question' => $text,
            'answer' => $ai_response,
            'tone' => $tone
        ));
    } else {
        Database::log('message_ignored', array(
            'user_id' => $from_id,
            'message' => $text,
            'relevance' => calculateRelevance($text)
        ));
    }
}

// ========== ОБРАБОТКА КОММЕНТАРИЕВ НА СТЕНЕ ==========
if ($data['type'] === 'wall_reply_new') {
    $comment = $data['object'];
    $from_id = $comment['from_id'];
    $text = trim($comment['text']);
    $post_id = $comment['post_id'];
    $comment_id = $comment['id'];
    $owner_id = $comment['owner_id'];

    if (Database::isMessageProcessed($comment_id, 'wall_comment', $post_id)) {
        Database::log('duplicate_wall_comment_blocked', array(
            'comment_id' => $comment_id,
            'post_id' => $post_id,
            'from_id' => $from_id
        ));
        ob_end_clean();
        exit('ok');
    }

    Database::markMessageProcessed($comment_id, 'wall_comment', $post_id);

    if ($from_id == -VK_GROUP_ID) {
        Database::log('ignored_own_bot_comment', array(
            'from_id' => $from_id,
            'text' => $text,
            'post_id' => $post_id
        ));
        ob_end_clean();
        exit('ok');
    }

    if ($from_id < 0 && $from_id != -VK_GROUP_ID) {
        Database::log('ignored_other_group_comment', array(
            'from_id' => $from_id,
            'text' => $text
        ));
        ob_end_clean();
        exit('ok');
    }

    if ($from_id > 0 && Database::isBlacklisted($from_id)) {
        $vk->deleteComment('wall', $owner_id, $comment_id);
        Database::log('blacklist_attempt_comment', array('user_id' => $from_id, 'post_id' => $post_id));
        ob_end_clean();
        exit('ok');
    }

    if ($from_id > 0) {
        Database::incrementMessages($from_id);
    }

    if ($from_id > 0 && AI::hasMat($text)) {
        $warnings = Database::addWarning($from_id, 'Мат в комментарии на стене');

        Database::log('mat_in_comment', array(
            'user_id' => $from_id,
            'post_id' => $post_id,
            'comment' => $text,
            'warnings' => $warnings
        ));

        Database::addSuspicious($from_id, 'mat_comment', array('post_id' => $post_id, 'text' => $text), 'high');

        $vk->deleteComment('wall', $owner_id, $comment_id);

        if ($warnings >= MAX_WARNINGS) {
            Database::addToBlacklist($from_id, "Мат в комментариях ({$warnings} предупреждений)");

            $user_info = $vk->getUser($from_id);
            $name = $user_info ? $user_info['first_name'] : 'Пользователь';

            $vk->createComment('wall', $owner_id, $post_id, 
                "⛔ [id{$from_id}|{$name}] забанен за мат! Добавлен в черный список."
            );

            AI::notifyAdmin("🚫 Пользователь [id{$from_id}|{$name}] забанен за мат в комментариях!\nПост: https://vk.com/wall{$owner_id}_{$post_id}");

            Database::resetWarnings($from_id);
        } else {
            $remaining = MAX_WARNINGS - $warnings;
            $vk->createComment('wall', $owner_id, $post_id,
                "⚠️ [id{$from_id}|Не матерись]! Предупреждение {$warnings}/" . MAX_WARNINGS
            );
        }

        ob_end_clean();
        exit('ok');
    }

    if ($from_id > 0) {
        $tone = AI::detectTone($text);
        Database::addToneHistory($from_id, $tone);
    } else {
        $tone = 'neutral';
    }

    $isReply = false;

    if (isset($comment['reply_to_comment']) && $comment['reply_to_comment'] > 0) {
        if (isset($comment['reply_to_user']) && $comment['reply_to_user'] == VK_GROUP_ID) {
            $isReply = true;
            Database::log('reply_to_bot_detected', array(
                'from_id' => $from_id,
                'reply_to_comment' => $comment['reply_to_comment']
            ));
        } else if (isset($comment['reply_to_user']) && $comment['reply_to_user'] != VK_GROUP_ID) {
            Database::log('ignored_reply_to_other_user', array(
                'from_id' => $from_id,
                'reply_to_user' => $comment['reply_to_user'],
                'post_id' => $post_id
            ));
            ob_end_clean();
            exit('ok');
        }
    }

    $isMention = (preg_match('/$$club' . VK_GROUP_ID . '\|.*?$$/', $text) === 1);

    if (AI::shouldRespond($text, $isReply, $isMention)) {

        if ($from_id > 0) {
            Database::incrementQuestions($from_id);
        }

        Database::log('comment_triggered', array(
            'user_id' => $from_id,
            'post_id' => $post_id,
            'comment' => $text,
            'tone' => $tone,
            'is_reply' => $isReply,
            'is_mention' => $isMention,
            'relevance' => calculateRelevance($text)
        ));

        $context_id = 'post_' . $post_id;
        Database::setContextType($context_id, 'post');

        $ai_response = AI::getResponse($text, $context_id, $from_id, $tone);

        $vk->createComment('wall', $owner_id, $post_id, $ai_response, $comment_id);

        if (hasCriticalWord($text)) {
            AI::notifyAdmin("🚨 КРИТИЧЕСКАЯ СИТУАЦИЯ в комментариях!\n\nПользователь: [id{$from_id}|{$from_id}]\nПост: https://vk.com/wall{$owner_id}_{$post_id}\nКомментарий: {$text}");
        }

        Database::log('comment_response', array(
            'user_id' => $from_id,
            'post_id' => $post_id,
            'question' => $text,
            'answer' => $ai_response
        ));
    } else {
        Database::log('comment_ignored_low_relevance', array(
            'user_id' => $from_id,
            'post_id' => $post_id,
            'text' => $text,
            'relevance' => calculateRelevance($text)
        ));
    }
}

// ========== ОБРАБОТКА КОММЕНТАРИЕВ К ФОТО ==========
if ($data['type'] === 'photo_comment_new') {
    $comment = $data['object'];
    $from_id = $comment['from_id'];
    $text = trim($comment['text']);
    $photo_id = $comment['photo_id'];
    $comment_id = $comment['id'];
    $photo_owner_id = $comment['photo_owner_id'];

    if (Database::isMessageProcessed($comment_id, 'photo_comment', $photo_id)) {
        Database::log('duplicate_photo_comment_blocked', array(
            'comment_id' => $comment_id,
            'photo_id' => $photo_id,
            'from_id' => $from_id
        ));
        ob_end_clean();
        exit('ok');
    }

    Database::markMessageProcessed($comment_id, 'photo_comment', $photo_id);

    if ($from_id <= 0) {
        Database::log('ignored_bot_photo_comment', array('from_id' => $from_id));
        ob_end_clean();
        exit('ok');
    }

    if (Database::isBlacklisted($from_id)) {
        $vk->deleteComment('photo', $photo_owner_id, $comment_id);
        ob_end_clean();
        exit('ok');
    }

    Database::incrementMessages($from_id);

    if (AI::hasMat($text)) {
        $warnings = Database::addWarning($from_id, 'Мат в комментарии к фото');
        Database::addSuspicious($from_id, 'mat_photo', array('photo_id' => $photo_id), 'high');
        $vk->deleteComment('photo', $photo_owner_id, $comment_id);

        if ($warnings >= MAX_WARNINGS) {
            Database::addToBlacklist($from_id, "Мат в комментариях к фото");
            AI::notifyAdmin("🚫 Пользователь [id{$from_id}|{$from_id}] забанен за мат в комментариях к фото!");
            Database::resetWarnings($from_id);
        } else {
            $remaining = MAX_WARNINGS - $warnings;
            $vk->createComment('photo', $photo_owner_id, $photo_id,
                "⚠️ [id{$from_id}|Не матерись]! Предупреждение {$warnings}/" . MAX_WARNINGS
            );
        }

        ob_end_clean();
        exit('ok');
    }

    $tone = AI::detectTone($text);
    Database::addToneHistory($from_id, $tone);

    $isReply = false;
    if (isset($comment['reply_to_comment']) && isset($comment['reply_to_user'])) {
        if ($comment['reply_to_user'] == VK_GROUP_ID) {
            $isReply = true;
        } else {
            Database::log('ignored_photo_reply_to_other', array(
                'from_id' => $from_id,
                'reply_to_user' => $comment['reply_to_user']
            ));
            ob_end_clean();
            exit('ok');
        }
    }

    $isMention = (preg_match('/$$club' . VK_GROUP_ID . '\|.*?$$/', $text) === 1);

    if (AI::shouldRespond($text, $isReply, $isMention)) {
        Database::incrementQuestions($from_id);

        $context_id = 'photo_' . $photo_id;
        Database::setContextType($context_id, 'photo');

        $ai_response = AI::getResponse($text, $context_id, $from_id, $tone);
        $vk->createComment('photo', $photo_owner_id, $photo_id, $ai_response, $comment_id);

        Database::log('photo_comment_response', array(
            'user_id' => $from_id,
            'photo_id' => $photo_id,
            'question' => $text,
            'answer' => $ai_response
        ));
    } else {
        Database::log('photo_comment_ignored', array(
            'user_id' => $from_id,
            'text' => $text,
            'relevance' => calculateRelevance($text)
        ));
    }
}

// ========== ОБРАБОТКА КОММЕНТАРИЕВ К ВИДЕО ==========
if ($data['type'] === 'video_comment_new') {
    $comment = $data['object'];
    $from_id = $comment['from_id'];
    $text = trim($comment['text']);
    $video_id = $comment['video_id'];
    $comment_id = $comment['id'];
    $video_owner_id = $comment['video_owner_id'];

    if (Database::isMessageProcessed($comment_id, 'video_comment', $video_id)) {
        Database::log('duplicate_video_comment_blocked', array(
            'comment_id' => $comment_id,
            'video_id' => $video_id,
            'from_id' => $from_id
        ));
        ob_end_clean();
        exit('ok');
    }

    Database::markMessageProcessed($comment_id, 'video_comment', $video_id);

    if ($from_id <= 0) {
        Database::log('ignored_bot_video_comment', array('from_id' => $from_id));
        ob_end_clean();
        exit('ok');
    }

    if (Database::isBlacklisted($from_id)) {
        $vk->deleteComment('video', $video_owner_id, $comment_id);
        ob_end_clean();
        exit('ok');
    }

    Database::incrementMessages($from_id);

    if (AI::hasMat($text)) {
        $warnings = Database::addWarning($from_id, 'Мат в комментарии к видео');
        Database::addSuspicious($from_id, 'mat_video', array('video_id' => $video_id), 'high');
        $vk->deleteComment('video', $video_owner_id, $comment_id);

        if ($warnings >= MAX_WARNINGS) {
            Database::addToBlacklist($from_id, "Мат в комментариях к видео");
            AI::notifyAdmin("🚫 Пользователь [id{$from_id}|{$from_id}] забанен за мат в комментариях к видео!");
            Database::resetWarnings($from_id);
        } else {
            $remaining = MAX_WARNINGS - $warnings;
            $vk->createComment('video', $video_owner_id, $video_id,
                "⚠️ [id{$from_id}|Не матерись]! Предупреждение {$warnings}/" . MAX_WARNINGS
            );
        }

        ob_end_clean();
        exit('ok');
    }

    $tone = AI::detectTone($text);
    Database::addToneHistory($from_id, $tone);

    $isReply = false;
    if (isset($comment['reply_to_comment']) && isset($comment['reply_to_user'])) {
        if ($comment['reply_to_user'] == VK_GROUP_ID) {
            $isReply = true;
        } else {
            Database::log('ignored_video_reply_to_other', array(
                'from_id' => $from_id,
                'reply_to_user' => $comment['reply_to_user']
            ));
            ob_end_clean();
            exit('ok');
        }
    }

    $isMention = (preg_match('/$$club' . VK_GROUP_ID . '\|.*?$$/', $text) === 1);

    if (AI::shouldRespond($text, $isReply, $isMention)) {
        Database::incrementQuestions($from_id);

        $context_id = 'video_' . $video_id;
        Database::setContextType($context_id, 'video');

        $ai_response = AI::getResponse($text, $context_id, $from_id, $tone);
        $vk->createComment('video', $video_owner_id, $video_id, $ai_response, $comment_id);

        Database::log('video_comment_response', array(
            'user_id' => $from_id,
            'video_id' => $video_id,
            'question' => $text,
            'answer' => $ai_response
        ));
    } else {
        Database::log('video_comment_ignored', array(
            'user_id' => $from_id,
            'text' => $text,
            'relevance' => calculateRelevance($text)
        ));
    }
}

// Очищаем буфер и выводим только "ok"
ob_end_clean();
exit('ok');