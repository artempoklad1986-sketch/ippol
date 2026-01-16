<?php
require_once 'config.php';

class Database {

    // ========== БАЗОВЫЕ ОПЕРАЦИИ С JSON ==========

    public static function readJSON($file) {
        if (!file_exists($file)) {
            @file_put_contents($file, '{}');
        }

        $content = @file_get_contents($file);
        if ($content === false) {
            return array();
        }

        $data = json_decode($content, true);
        return is_array($data) ? $data : array();
    }

    public static function writeJSON($file, $data) {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return @file_put_contents($file, $json) !== false;
    }

    // ========== ЗАЩИТА ОТ ДУБЛЕЙ СОБЫТИЙ ==========

    public static function isEventProcessed($event_id) {
        if (empty($event_id)) return false;

        $events = self::readJSON(PROCESSED_EVENTS_DB);

        $current_time = time();
        $events = array_filter($events, function($timestamp) use ($current_time) {
            return ($current_time - $timestamp) < 600;
        });

        self::writeJSON(PROCESSED_EVENTS_DB, $events);

        return isset($events[$event_id]);
    }

    public static function markEventProcessed($event_id) {
        if (empty($event_id)) return false;

        $events = self::readJSON(PROCESSED_EVENTS_DB);
        $events[$event_id] = time();

        if (count($events) > 1000) {
            arsort($events);
            $events = array_slice($events, 0, 1000, true);
        }

        return self::writeJSON(PROCESSED_EVENTS_DB, $events);
    }

    public static function isMessageProcessed($message_id, $type, $peer_id = null) {
        if (empty($message_id)) return false;

        $messages = self::readJSON(PROCESSED_MESSAGES_DB);

        $key = ($peer_id !== null)
            ? ($type . '_' . $peer_id . '_' . $message_id)
            : ($type . '_' . $message_id);

        $current_time = time();
        $messages = array_filter($messages, function($data) use ($current_time) {
            return isset($data['timestamp']) && (($current_time - $data['timestamp']) < 900);
        });

        self::writeJSON(PROCESSED_MESSAGES_DB, $messages);

        return isset($messages[$key]);
    }

    public static function markMessageProcessed($message_id, $type, $peer_id = null) {
        if (empty($message_id)) return false;

        $messages = self::readJSON(PROCESSED_MESSAGES_DB);

        $key = ($peer_id !== null)
            ? ($type . '_' . $peer_id . '_' . $message_id)
            : ($type . '_' . $message_id);

        $messages[$key] = array(
            'message_id' => $message_id,
            'type' => $type,
            'peer_id' => $peer_id,
            'timestamp' => time()
        );

        if (count($messages) > 2000) {
            uasort($messages, function($a, $b) {
                return (isset($b['timestamp']) ? $b['timestamp'] : 0) - (isset($a['timestamp']) ? $a['timestamp'] : 0);
            });
            $messages = array_slice($messages, 0, 2000, true);
        }

        self::log('message_marked_processed', array(
            'message_id' => $message_id,
            'type' => $type,
            'peer_id' => $peer_id,
            'key' => $key
        ));

        return self::writeJSON(PROCESSED_MESSAGES_DB, $messages);
    }

    public static function cleanProcessedData() {
        $events_cleaned = 0;
        $messages_cleaned = 0;

        $events = self::readJSON(PROCESSED_EVENTS_DB);
        $current_time = time();
        $old_count = count($events);

        $events = array_filter($events, function($timestamp) use ($current_time) {
            return ($current_time - $timestamp) < 600;
        });

        $events_cleaned = $old_count - count($events);
        self::writeJSON(PROCESSED_EVENTS_DB, $events);

        $messages = self::readJSON(PROCESSED_MESSAGES_DB);
        $old_count = count($messages);

        $messages = array_filter($messages, function($data) use ($current_time) {
            return isset($data['timestamp']) && (($current_time - $data['timestamp']) < 900);
        });

        $messages_cleaned = $old_count - count($messages);
        self::writeJSON(PROCESSED_MESSAGES_DB, $messages);

        self::log('processed_data_cleaned', array(
            'events_cleaned' => $events_cleaned,
            'messages_cleaned' => $messages_cleaned
        ));

        return array(
            'events_cleaned' => $events_cleaned,
            'messages_cleaned' => $messages_cleaned
        );
    }

    public static function getProcessedStats() {
        $events = self::readJSON(PROCESSED_EVENTS_DB);
        $messages = self::readJSON(PROCESSED_MESSAGES_DB);

        $message_types = array();
        foreach ($messages as $data) {
            $type = isset($data['type']) ? $data['type'] : 'unknown';
            if (!isset($message_types[$type])) $message_types[$type] = 0;
            $message_types[$type]++;
        }

        return array(
            'total_events' => count($events),
            'total_messages' => count($messages),
            'message_types' => $message_types
        );
    }

    // ========== ПОЛЬЗОВАТЕЛИ ==========

    public static function getUser($user_id) {
        $users = self::readJSON(USERS_DB);
        return isset($users[$user_id]) ? $users[$user_id] : null;
    }

    public static function saveUser($user_id, $data) {
        $users = self::readJSON(USERS_DB);

        if (!isset($users[$user_id])) {
            $users[$user_id] = array(
                'id' => $user_id,
                'first_seen' => time(),
                'message_count' => 0,
                'questions_count' => 0,
                'warnings' => 0,
                'tone_history' => array(),
                'last_question' => null,
                'reputation' => 0
            );
        }

        $users[$user_id] = array_merge($users[$user_id], $data);
        $users[$user_id]['last_activity'] = time();

        return self::writeJSON(USERS_DB, $users);
    }

    public static function incrementMessages($user_id) {
        $user = self::getUser($user_id);
        if ($user === null) $user = array('message_count' => 0);
        $user['message_count'] = (isset($user['message_count']) ? $user['message_count'] : 0) + 1;
        return self::saveUser($user_id, $user);
    }

    public static function incrementQuestions($user_id) {
        $user = self::getUser($user_id);
        if ($user === null) $user = array('questions_count' => 0);
        $user['questions_count'] = (isset($user['questions_count']) ? $user['questions_count'] : 0) + 1;
        return self::saveUser($user_id, $user);
    }

    public static function addToneHistory($user_id, $tone) {
        $user = self::getUser($user_id);
        if ($user === null) $user = array('tone_history' => array());

        if (!isset($user['tone_history'])) $user['tone_history'] = array();

        $user['tone_history'][] = array('tone' => $tone, 'time' => time());

        if (count($user['tone_history']) > 20) {
            $user['tone_history'] = array_slice($user['tone_history'], -20);
        }

        return self::saveUser($user_id, $user);
    }

    public static function getUserToneStats($user_id) {
        $user = self::getUser($user_id);
        if ($user === null || !isset($user['tone_history'])) return array('neutral' => 100);

        $tones = array();
        foreach ($user['tone_history'] as $entry) {
            $tone = $entry['tone'];
            if (!isset($tones[$tone])) $tones[$tone] = 0;
            $tones[$tone]++;
        }

        $total = count($user['tone_history']);
        $percentages = array();
        foreach ($tones as $tone => $count) {
            $percentages[$tone] = round(($count / $total) * 100, 1);
        }

        return $percentages;
    }

    public static function changeReputation($user_id, $delta) {
        $user = self::getUser($user_id);
        if ($user === null) $user = array('reputation' => 0);
        if (!isset($user['reputation'])) $user['reputation'] = 0;

        $user['reputation'] += $delta;
        return self::saveUser($user_id, $user);
    }

    // ========== ПРЕДУПРЕЖДЕНИЯ ==========

    public static function getWarnings($user_id) {
        $warnings = self::readJSON(WARNINGS_DB);
        return isset($warnings[$user_id]) ? $warnings[$user_id] : 0;
    }

    public static function addWarning($user_id, $reason = '') {
        $warnings = self::readJSON(WARNINGS_DB);
        $warnings[$user_id] = (isset($warnings[$user_id]) ? $warnings[$user_id] : 0) + 1;
        self::writeJSON(WARNINGS_DB, $warnings);

        self::log('warning_added', array(
            'user_id' => $user_id,
            'warnings' => $warnings[$user_id],
            'reason' => $reason
        ));

        self::changeReputation($user_id, -10);

        return $warnings[$user_id];
    }

    public static function resetWarnings($user_id) {
        $warnings = self::readJSON(WARNINGS_DB);
        $warnings[$user_id] = 0;
        return self::writeJSON(WARNINGS_DB, $warnings);
    }

    public static function getAllWarnings() {
        return self::readJSON(WARNINGS_DB);
    }

    // ========== ЧЕРНЫЙ/БЕЛЫЙ СПИСКИ ==========

    public static function addToBlacklist($user_id, $reason = '') {
        $blacklist = self::readJSON(BLACKLIST_DB);
        $blacklist[$user_id] = array('added' => time(), 'reason' => $reason);
        self::writeJSON(BLACKLIST_DB, $blacklist);

        self::log('blacklist_add', array('user_id' => $user_id, 'reason' => $reason));

        require_once 'ai.php';
        AI::notifyAdmin("🚫 Пользователь [id{$user_id}|{$user_id}] добавлен в ЧС\nПричина: {$reason}");
    }

    public static function removeFromBlacklist($user_id) {
        $blacklist = self::readJSON(BLACKLIST_DB);
        unset($blacklist[$user_id]);
        return self::writeJSON(BLACKLIST_DB, $blacklist);
    }

    public static function isBlacklisted($user_id) {
        $blacklist = self::readJSON(BLACKLIST_DB);
        return isset($blacklist[$user_id]);
    }

    public static function getBlacklist() {
        return self::readJSON(BLACKLIST_DB);
    }

    public static function addToWhitelist($user_id, $note = '') {
        $whitelist = self::readJSON(WHITELIST_DB);
        $whitelist[$user_id] = array('added' => time(), 'note' => $note);
        return self::writeJSON(WHITELIST_DB, $whitelist);
    }

    public static function removeFromWhitelist($user_id) {
        $whitelist = self::readJSON(WHITELIST_DB);
        unset($whitelist[$user_id]);
        return self::writeJSON(WHITELIST_DB, $whitelist);
    }

    public static function isWhitelisted($user_id) {
        $whitelist = self::readJSON(WHITELIST_DB);
        return isset($whitelist[$user_id]);
    }

    public static function getWhitelist() {
        return self::readJSON(WHITELIST_DB);
    }

    // ========== ПОДОЗРИТЕЛЬНАЯ АКТИВНОСТЬ ==========

    public static function addSuspicious($user_id, $type, $data, $severity = 'medium') {
        $suspicious = self::readJSON(SUSPICIOUS_DB);

        if (!isset($suspicious[$user_id])) $suspicious[$user_id] = array();

        $suspicious[$user_id][] = array(
            'time' => time(),
            'type' => $type,
            'data' => $data,
            'severity' => $severity,
            'reviewed' => false
        );

        if (count($suspicious[$user_id]) > 50) {
            $suspicious[$user_id] = array_slice($suspicious[$user_id], -50);
        }

        self::writeJSON(SUSPICIOUS_DB, $suspicious);

        if ($severity === 'high') {
            require_once 'ai.php';
            AI::notifyAdmin("⚠️ ПОДОЗРИТЕЛЬНАЯ АКТИВНОСТЬ!\n\nПользователь: [id{$user_id}|{$user_id}]\nТип: {$type}\nДанные: " . json_encode($data, JSON_UNESCAPED_UNICODE));
        }

        self::log('suspicious_activity', array(
            'user_id' => $user_id,
            'type' => $type,
            'severity' => $severity
        ));
    }

    public static function getSuspicious($user_id = null) {
        $suspicious = self::readJSON(SUSPICIOUS_DB);
        if ($user_id !== null) return isset($suspicious[$user_id]) ? $suspicious[$user_id] : array();
        return $suspicious;
    }

    public static function markSuspiciousReviewed($user_id, $index) {
        $suspicious = self::readJSON(SUSPICIOUS_DB);

        if (isset($suspicious[$user_id][$index])) {
            $suspicious[$user_id][$index]['reviewed'] = true;
            $suspicious[$user_id][$index]['reviewed_time'] = time();
            return self::writeJSON(SUSPICIOUS_DB, $suspicious);
        }

        return false;
    }

    public static function getUnreviewedSuspicious() {
        $suspicious = self::readJSON(SUSPICIOUS_DB);
        $unreviewed = array();

        foreach ($suspicious as $user_id => $entries) {
            foreach ($entries as $entry) {
                if (empty($entry['reviewed'])) {
                    if (!isset($unreviewed[$user_id])) $unreviewed[$user_id] = array();
                    $unreviewed[$user_id][] = $entry;
                }
            }
        }

        return $unreviewed;
    }

    // ========== БАЗА ЗНАНИЙ ==========

    public static function addKnowledge($info, $category = 'general') {
        $knowledge = self::readJSON(KNOWLEDGE_DB);

        $knowledge[] = array(
            'id' => uniqid(),
            'info' => $info,
            'category' => $category,
            'added' => time()
        );

        self::writeJSON(KNOWLEDGE_DB, $knowledge);
        self::log('knowledge_added', array('info' => $info, 'category' => $category));
    }

    public static function getKnowledge($category = null) {
        $knowledge = self::readJSON(KNOWLEDGE_DB);

        if ($category !== null) {
            return array_values(array_filter($knowledge, function($item) use ($category) {
                return isset($item['category']) && $item['category'] === $category;
            }));
        }

        return $knowledge;
    }

    public static function deleteKnowledge($id) {
        $knowledge = self::readJSON(KNOWLEDGE_DB);

        $knowledge = array_values(array_filter($knowledge, function($item) use ($id) {
            return isset($item['id']) && $item['id'] !== $id;
        }));

        return self::writeJSON(KNOWLEDGE_DB, $knowledge);
    }

    // ========== КОНТЕКСТ ДИАЛОГОВ ==========

    public static function getContext($peer_id) {
        $contexts = self::readJSON(CONTEXT_DB);

        if (!isset($contexts[$peer_id])) return array();

        $context = $contexts[$peer_id];

        if (isset($context['last_update'])) {
            if (time() - $context['last_update'] > CONTEXT_LIFETIME) {
                self::clearContext($peer_id);
                return array();
            }
        }

        return isset($context['messages']) ? $context['messages'] : array();
    }

    public static function addToContext($peer_id, $role, $content) {
        $contexts = self::readJSON(CONTEXT_DB);

        if (!isset($contexts[$peer_id])) {
            $contexts[$peer_id] = array(
                'messages' => array(),
                'created' => time(),
                'type' => 'unknown'
            );
        }

        $contexts[$peer_id]['messages'][] = array(
            'role' => $role,
            'content' => $content,
            'time' => time()
        );

        $contexts[$peer_id]['last_update'] = time();

        if (count($contexts[$peer_id]['messages']) > CONTEXT_MESSAGES) {
            $contexts[$peer_id]['messages'] = array_slice($contexts[$peer_id]['messages'], -CONTEXT_MESSAGES);
        }

        return self::writeJSON(CONTEXT_DB, $contexts);
    }

    public static function setContextType($peer_id, $type) {
        $contexts = self::readJSON(CONTEXT_DB);
        if (isset($contexts[$peer_id])) {
            $contexts[$peer_id]['type'] = $type;
            return self::writeJSON(CONTEXT_DB, $contexts);
        }
        return false;
    }

    public static function clearContext($peer_id) {
        $contexts = self::readJSON(CONTEXT_DB);
        unset($contexts[$peer_id]);
        return self::writeJSON(CONTEXT_DB, $contexts);
    }

    public static function getAllContexts() {
        return self::readJSON(CONTEXT_DB);
    }

    public static function cleanOldContexts() {
        $contexts = self::readJSON(CONTEXT_DB);
        $current_time = time();
        $cleaned = 0;

        foreach ($contexts as $peer_id => $context) {
            if (isset($context['last_update']) && ($current_time - $context['last_update'] > CONTEXT_LIFETIME)) {
                unset($contexts[$peer_id]);
                $cleaned++;
            }
        }

        if ($cleaned > 0) self::writeJSON(CONTEXT_DB, $contexts);
        return $cleaned;
    }

    public static function getContextsByType($type) {
        $contexts = self::readJSON(CONTEXT_DB);
        $filtered = array();

        foreach ($contexts as $peer_id => $context) {
            if (isset($context['type']) && $context['type'] === $type) {
                $filtered[$peer_id] = $context;
            }
        }

        return $filtered;
    }

    // ========== SETTINGS (настройки для админки: промпт, вероятность и т.д.) ==========

    public static function getSetting($key, $default = null) {
        if ($key === null || $key === '') return $default;
        $settings = self::readJSON(SETTINGS_DB);
        return array_key_exists($key, $settings) ? $settings[$key] : $default;
    }

    public static function setSetting($key, $value) {
        if ($key === null || $key === '') return false;
        $settings = self::readJSON(SETTINGS_DB);
        $settings[$key] = $value;

        self::log('setting_updated', array(
            'key' => $key,
            'value_type' => gettype($value)
        ));

        return self::writeJSON(SETTINGS_DB, $settings);
    }

    public static function getAllSettings() {
        return self::readJSON(SETTINGS_DB);
    }

    // ========== DAILY TASKS (задание дня) ==========

    private static function normalizeDateYmd($dateYmd) {
        if (empty($dateYmd)) return date('Y-m-d');
        // ожидаем YYYY-MM-DD
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd) ? $dateYmd : date('Y-m-d');
    }

    public static function setDailyTask($dateYmd, $text, $enabled = true) {
        $dateYmd = self::normalizeDateYmd($dateYmd);
        $tasks = self::readJSON(DAILY_TASKS_DB);

        $tasks[$dateYmd] = array(
            'text' => (string)$text,
            'enabled' => (bool)$enabled,
            'updated_at' => time()
        );

        self::log('daily_task_set', array(
            'date' => $dateYmd,
            'enabled' => (bool)$enabled,
            'len' => mb_strlen((string)$text, 'UTF-8')
        ));

        return self::writeJSON(DAILY_TASKS_DB, $tasks);
    }

    public static function getDailyTask($dateYmd = null) {
        $dateYmd = self::normalizeDateYmd($dateYmd);
        $tasks = self::readJSON(DAILY_TASKS_DB);

        if (!isset($tasks[$dateYmd])) return null;

        $t = $tasks[$dateYmd];
        if (!is_array($t)) return null;
        if (isset($t['enabled']) && !$t['enabled']) return null;
        if (empty($t['text'])) return null;

        return array(
            'date' => $dateYmd,
            'text' => $t['text'],
            'enabled' => isset($t['enabled']) ? (bool)$t['enabled'] : true,
            'updated_at' => isset($t['updated_at']) ? (int)$t['updated_at'] : null
        );
    }

    public static function listDailyTasks($limit = 30, $fromYmd = null) {
        $fromYmd = self::normalizeDateYmd($fromYmd);
        $tasks = self::readJSON(DAILY_TASKS_DB);
        if (empty($tasks) || !is_array($tasks)) return array();

        ksort($tasks); // по дате
        $out = array();

        foreach ($tasks as $date => $t) {
            if ($date < $fromYmd) continue;
            if (!is_array($t)) continue;
            $out[] = array(
                'date' => $date,
                'text' => isset($t['text']) ? $t['text'] : '',
                'enabled' => isset($t['enabled']) ? (bool)$t['enabled'] : true,
                'updated_at' => isset($t['updated_at']) ? (int)$t['updated_at'] : null
            );
            if (count($out) >= $limit) break;
        }

        return $out;
    }

    // ========== ТРЕКИНГ ПОКАЗА "НОВОСТИ ДНЯ" (антиспам) ==========
    // Храним внутри SETTINGS_DB ключом daily_task_state.
    // Формат: ['peers' => [peer_id => ['last_shown_at'=>time, 'cooldown_left'=>int]]]
    public static function getDailyTaskState() {
        $state = self::getSetting('daily_task_state', array());
        return is_array($state) ? $state : array();
    }

    public static function setDailyTaskState($state) {
        if (!is_array($state)) $state = array();
        return self::setSetting('daily_task_state', $state);
    }

    public static function canShowDailyTaskForPeer($peer_id) {
        $peer_id = (string)$peer_id;
        $cooldown = (int)self::getSetting('daily_task_cooldown', DAILY_TASK_COOLDOWN_DEFAULT);

        $state = self::getDailyTaskState();
        if (!isset($state['peers']) || !is_array($state['peers'])) $state['peers'] = array();

        if (!isset($state['peers'][$peer_id])) return true;

        $p = $state['peers'][$peer_id];
        $left = isset($p['cooldown_left']) ? (int)$p['cooldown_left'] : 0;

        return $left <= 0;
    }

    public static function tickDailyTaskCooldown($peer_id) {
        // уменьшает cooldown_left на 1 после каждого ответа
        $peer_id = (string)$peer_id;

        $state = self::getDailyTaskState();
        if (!isset($state['peers']) || !is_array($state['peers'])) $state['peers'] = array();

        if (!isset($state['peers'][$peer_id])) {
            $state['peers'][$peer_id] = array('cooldown_left' => 0, 'last_shown_at' => null);
        }

        $left = isset($state['peers'][$peer_id]['cooldown_left']) ? (int)$state['peers'][$peer_id]['cooldown_left'] : 0;
        $left = max(0, $left - 1);
        $state['peers'][$peer_id]['cooldown_left'] = $left;

        self::setDailyTaskState($state);
    }

    public static function markDailyTaskShown($peer_id) {
        $peer_id = (string)$peer_id;
        $cooldown = (int)self::getSetting('daily_task_cooldown', DAILY_TASK_COOLDOWN_DEFAULT);

        $state = self::getDailyTaskState();
        if (!isset($state['peers']) || !is_array($state['peers'])) $state['peers'] = array();

        $state['peers'][$peer_id] = array(
            'last_shown_at' => time(),
            'cooldown_left' => $cooldown
        );

        self::setDailyTaskState($state);
    }

    // ========== ЛОГИРОВАНИЕ ==========

    public static function log($type, $data) {
        $logs = self::readJSON(LOGS_DB);

        $logs[] = array(
            'time' => time(),
            'datetime' => date('Y-m-d H:i:s'),
            'type' => $type,
            'data' => $data
        );

        if (count($logs) > 2000) $logs = array_slice($logs, -2000);

        return self::writeJSON(LOGS_DB, $logs);
    }

    public static function getLogs($limit = 100, $type = null) {
        $logs = self::readJSON(LOGS_DB);

        if ($type !== null) {
            $logs = array_values(array_filter($logs, function($log) use ($type) {
                return isset($log['type']) && $log['type'] === $type;
            }));
        }

        return array_slice($logs, -$limit);
    }

    public static function getLogsByUser($user_id, $limit = 50) {
        $logs = self::readJSON(LOGS_DB);

        $filtered = array_values(array_filter($logs, function($log) use ($user_id) {
            return isset($log['data']['user_id']) && $log['data']['user_id'] == $user_id;
        }));

        return array_slice($filtered, -$limit);
    }

    // ========== СТАТИСТИКА ==========

    public static function getStats() {
        $users = self::readJSON(USERS_DB);
        $warnings = self::readJSON(WARNINGS_DB);
        $logs = self::readJSON(LOGS_DB);
        $contexts = self::readJSON(CONTEXT_DB);
        $blacklist = self::readJSON(BLACKLIST_DB);
        $whitelist = self::readJSON(WHITELIST_DB);
        $suspicious = self::readJSON(SUSPICIOUS_DB);
        $knowledge = self::readJSON(KNOWLEDGE_DB);
        $cache = self::readJSON(CACHE_DB);

        $users_with_warnings = 0;
        foreach ($warnings as $w) if ($w > 0) $users_with_warnings++;

        $total_questions = 0;
        foreach ($users as $user) {
            if (isset($user['questions_count'])) $total_questions += $user['questions_count'];
        }

        $unreviewed_suspicious = count(self::getUnreviewedSuspicious());

        $total_context_messages = 0;
        foreach ($contexts as $context) {
            if (isset($context['messages'])) $total_context_messages += count($context['messages']);
        }

        return array(
            'total_users' => count($users),
            'total_warnings' => array_sum($warnings),
            'users_with_warnings' => $users_with_warnings,
            'total_logs' => count($logs),
            'total_contexts' => count($contexts),
            'total_context_messages' => $total_context_messages,
            'blacklist_count' => count($blacklist),
            'whitelist_count' => count($whitelist),
            'suspicious_count' => count($suspicious),
            'unreviewed_suspicious' => $unreviewed_suspicious,
            'knowledge_count' => count($knowledge),
            'cache_size' => count($cache),
            'total_questions' => $total_questions
        );
    }

    public static function getDetailedStats() {
        $stats = self::getStats();
        $users = self::readJSON(USERS_DB);

        // Топ активных пользователей
        usort($users, function($a, $b) {
            $a_count = isset($a['message_count']) ? $a['message_count'] : 0;
            $b_count = isset($b['message_count']) ? $b['message_count'] : 0;
            return $b_count - $a_count;
        });

        $stats['top_users'] = array_slice($users, 0, 10);

        // Статистика по типам логов
        $logs = self::readJSON(LOGS_DB);
        $log_types = array();

        foreach ($logs as $log) {
            $type = $log['type'];
            if (!isset($log_types[$type])) $log_types[$type] = 0;
            $log_types[$type]++;
        }

        arsort($log_types);
        $stats['log_types'] = $log_types;

        $stats['processed'] = self::getProcessedStats();

        return $stats;
    }
}