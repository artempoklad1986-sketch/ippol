<?php
require_once 'config.php';

class VK_API {

    private $token;
    private $version;

    public function __construct($token = VK_TOKEN, $version = VK_API_VERSION) {
        $this->token = $token;
        $this->version = $version;
    }

    // Вызов метода API
    public function call($method, $params = array()) {
        $params['access_token'] = $this->token;
        $params['v'] = $this->version;

        $url = 'https://api.vk.com/method/' . $method;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code != 200) {
            Database::log('vk_api_error', array(
                'method' => $method,
                'http_code' => $http_code,
                'response' => $response
            ));
            return false;
        }

        $result = json_decode($response, true);

        if (isset($result['error'])) {
            Database::log('vk_api_error', array(
                'method' => $method,
                'error' => $result['error']
            ));
            return false;
        }

        return isset($result['response']) ? $result['response'] : false;
    }

    // ========== СООБЩЕНИЯ ==========

    // Отправка сообщения
    public function sendMessage($peer_id, $message, $keyboard = null, $reply_to = null) {
        $params = array(
            'peer_id' => $peer_id,
            'message' => $message,
            'random_id' => rand(0, 999999999)
        );

        if ($keyboard) {
            $params['keyboard'] = json_encode($keyboard, JSON_UNESCAPED_UNICODE);
        }

        if ($reply_to) {
            $params['reply_to'] = $reply_to;
        }

        return $this->call('messages.send', $params);
    }

    // Удалить сообщение
    public function deleteMessage($message_id, $peer_id) {
        return $this->call('messages.delete', array(
            'message_ids' => $message_id,
            'delete_for_all' => 1,
            'peer_id' => $peer_id
        ));
    }

    // Кикнуть пользователя из беседы
    public function kickUser($chat_id, $user_id) {
        return $this->call('messages.removeChatUser', array(
            'chat_id' => $chat_id,
            'member_id' => $user_id
        ));
    }

    // ========== ПОЛЬЗОВАТЕЛИ ==========

    // Получить информацию о пользователе
    public function getUser($user_id) {
        $result = $this->call('users.get', array(
            'user_ids' => $user_id,
            'fields' => 'first_name,last_name,photo_100'
        ));

        return (is_array($result) && isset($result[0])) ? $result[0] : null;
    }

    // ДОБАВЛЕН: Получить пользователя с отладочной информацией
    public function getUserWithDebug($user_id, $debug_context = '') {
        $result = $this->call('users.get', array(
            'user_ids' => $user_id,
            'fields' => 'first_name,last_name,photo_100'
        ));

        // Логирование для отладки путаницы имен
        Database::log('user_debug', array(
            'context' => $debug_context,
            'requested_user_id' => $user_id,
            'api_response' => $result,
            'timestamp' => date('Y-m-d H:i:s')
        ));

        return (is_array($result) && isset($result[0])) ? $result[0] : null;
    }

    // Получить несколько пользователей
    public function getUsers($user_ids) {
        if (is_array($user_ids)) {
            $user_ids = implode(',', $user_ids);
        }

        return $this->call('users.get', array(
            'user_ids' => $user_ids,
            'fields' => 'first_name,last_name,photo_100'
        ));
    }

    // ДОБАВЛЕН: Безопасное получение имени пользователя с кешем
    public function getUserName($user_id, $use_cache = true) {
        static $name_cache = array();

        // Проверяем кеш
        if ($use_cache && isset($name_cache[$user_id])) {
            return $name_cache[$user_id];
        }

        // Получаем пользователя
        $user = $this->getUser($user_id);

        if ($user && isset($user['first_name'])) {
            $full_name = $user['first_name'];
            if (isset($user['last_name'])) {
                $full_name .= ' ' . $user['last_name'];
            }

            // Сохраняем в кеш
            $name_cache[$user_id] = array(
                'first_name' => $user['first_name'],
                'last_name' => isset($user['last_name']) ? $user['last_name'] : '',
                'full_name' => $full_name,
                'cached_at' => time()
            );

            return $name_cache[$user_id];
        }

        return null;
    }

    // ========== КОММЕНТАРИИ НА СТЕНЕ ==========

    // Создать комментарий к посту на стене
    public function createWallComment($owner_id, $post_id, $message, $reply_to_comment = null) {
        $params = array(
            'owner_id' => $owner_id,
            'post_id' => $post_id,
            'message' => $message
        );

        if ($reply_to_comment) {
            $params['reply_to_comment'] = $reply_to_comment;
        }

        return $this->call('wall.createComment', $params);
    }

    // Удалить комментарий со стены
    public function deleteWallComment($owner_id, $comment_id) {
        return $this->call('wall.deleteComment', array(
            'owner_id' => $owner_id,
            'comment_id' => $comment_id
        ));
    }

    // Получить комментарии к посту
    public function getWallComments($owner_id, $post_id, $count = 10, $offset = 0) {
        return $this->call('wall.getComments', array(
            'owner_id' => $owner_id,
            'post_id' => $post_id,
            'count' => $count,
            'offset' => $offset,
            'sort' => 'desc',
            'need_likes' => 1
        ));
    }

    // ========== КОММЕНТАРИИ К ФОТО ==========

    // Создать комментарий к фото
    public function createPhotoComment($owner_id, $photo_id, $message, $reply_to_comment = null) {
        $params = array(
            'owner_id' => $owner_id,
            'photo_id' => $photo_id,
            'message' => $message
        );

        if ($reply_to_comment) {
            $params['reply_to_comment'] = $reply_to_comment;
        }

        return $this->call('photos.createComment', $params);
    }

    // Удалить комментарий к фото
    public function deletePhotoComment($owner_id, $comment_id) {
        return $this->call('photos.deleteComment', array(
            'owner_id' => $owner_id,
            'comment_id' => $comment_id
        ));
    }

    // Получить комментарии к фото
    public function getPhotoComments($owner_id, $photo_id, $count = 10, $offset = 0) {
        return $this->call('photos.getComments', array(
            'owner_id' => $owner_id,
            'photo_id' => $photo_id,
            'count' => $count,
            'offset' => $offset,
            'sort' => 'desc',
            'need_likes' => 1
        ));
    }

    // ========== КОММЕНТАРИИ К ВИДЕО ==========

    // Создать комментарий к видео
    public function createVideoComment($owner_id, $video_id, $message, $reply_to_comment = null) {
        $params = array(
            'owner_id' => $owner_id,
            'video_id' => $video_id,
            'message' => $message
        );

        if ($reply_to_comment) {
            $params['reply_to_comment'] = $reply_to_comment;
        }

        return $this->call('video.createComment', $params);
    }

    // Удалить комментарий к видео
    public function deleteVideoComment($owner_id, $comment_id) {
        return $this->call('video.deleteComment', array(
            'owner_id' => $owner_id,
            'comment_id' => $comment_id
        ));
    }

    // Получить комментарии к видео
    public function getVideoComments($owner_id, $video_id, $count = 10, $offset = 0) {
        return $this->call('video.getComments', array(
            'owner_id' => $owner_id,
            'video_id' => $video_id,
            'count' => $count,
            'offset' => $offset,
            'sort' => 'desc',
            'need_likes' => 1
        ));
    }

    // ========== УНИВЕРСАЛЬНЫЙ МЕТОД ДЛЯ КОММЕНТАРИЕВ ==========

    // Создать комментарий (универсальный метод)
    public function createComment($type, $owner_id, $item_id, $message, $reply_to_comment = null) {
        switch ($type) {
            case 'wall':
                return $this->createWallComment($owner_id, $item_id, $message, $reply_to_comment);
            case 'photo':
                return $this->createPhotoComment($owner_id, $item_id, $message, $reply_to_comment);
            case 'video':
                return $this->createVideoComment($owner_id, $item_id, $message, $reply_to_comment);
            default:
                Database::log('vk_api_error', array(
                    'message' => 'Unknown comment type',
                    'type' => $type
                ));
                return false;
        }
    }

    // Удалить комментарий (универсальный метод)
    public function deleteComment($type, $owner_id, $comment_id) {
        switch ($type) {
            case 'wall':
                return $this->deleteWallComment($owner_id, $comment_id);
            case 'photo':
                return $this->deletePhotoComment($owner_id, $comment_id);
            case 'video':
                return $this->deleteVideoComment($owner_id, $comment_id);
            default:
                Database::log('vk_api_error', array(
                    'message' => 'Unknown comment type',
                    'type' => $type
                ));
                return false;
        }
    }

    // Получить комментарии (универсальный метод)
    public function getComments($type, $owner_id, $item_id, $count = 10, $offset = 0) {
        switch ($type) {
            case 'wall':
                return $this->getWallComments($owner_id, $item_id, $count, $offset);
            case 'photo':
                return $this->getPhotoComments($owner_id, $item_id, $count, $offset);
            case 'video':
                return $this->getVideoComments($owner_id, $item_id, $count, $offset);
            default:
                Database::log('vk_api_error', array(
                    'message' => 'Unknown comment type',
                    'type' => $type
                ));
                return false;
        }
    }

    // ========== СТЕНА ==========

    // Получить пост со стены
    public function getWallPost($owner_id, $post_id) {
        $result = $this->call('wall.getById', array(
            'posts' => $owner_id . '_' . $post_id,
            'extended' => 1
        ));

        return (is_array($result) && isset($result['items'][0])) ? $result['items'][0] : null;
    }

    // Создать пост на стене
    public function createWallPost($owner_id, $message, $attachments = null) {
        $params = array(
            'owner_id' => $owner_id,
            'message' => $message,
            'from_group' => 1
        );

        if ($attachments) {
            $params['attachments'] = $attachments;
        }

        return $this->call('wall.post', $params);
    }

    // Удалить пост со стены
    public function deleteWallPost($owner_id, $post_id) {
        return $this->call('wall.delete', array(
            'owner_id' => $owner_id,
            'post_id' => $post_id
        ));
    }

    // ========== СООБЩЕСТВО ==========

    // Получить информацию о сообществе
    public function getGroup($group_id) {
        $result = $this->call('groups.getById', array(
            'group_id' => $group_id,
            'fields' => 'description,members_count,status'
        ));

        return (is_array($result) && isset($result[0])) ? $result[0] : null;
    }

    // Получить участников сообщества
    public function getGroupMembers($group_id, $count = 100, $offset = 0) {
        return $this->call('groups.getMembers', array(
            'group_id' => $group_id,
            'count' => $count,
            'offset' => $offset,
            'fields' => 'first_name,last_name'
        ));
    }

    // Проверить, является ли пользователь участником
    public function isGroupMember($group_id, $user_id) {
        $result = $this->call('groups.isMember', array(
            'group_id' => $group_id,
            'user_id' => $user_id
        ));

        return $result === 1;
    }

    // ========== ЛАЙКИ ==========

    // Поставить лайк
    public function addLike($type, $owner_id, $item_id) {
        return $this->call('likes.add', array(
            'type' => $type,
            'owner_id' => $owner_id,
            'item_id' => $item_id
        ));
    }

    // Убрать лайк
    public function deleteLike($type, $owner_id, $item_id) {
        return $this->call('likes.delete', array(
            'type' => $type,
            'owner_id' => $owner_id,
            'item_id' => $item_id
        ));
    }

    // ========== УТИЛИТЫ ==========

    // Получить короткую ссылку
    public function getShortLink($url) {
        return $this->call('utils.getShortLink', array(
            'url' => $url
        ));
    }

    // Проверить ссылку
    public function checkLink($url) {
        return $this->call('utils.checkLink', array(
            'url' => $url
        ));
    }

    // Получить время сервера VK
    public function getServerTime() {
        return $this->call('utils.getServerTime');
    }

    // ========== СТАТИСТИКА ==========

    // Получить статистику сообщества
    public function getGroupStats($group_id, $date_from = null, $date_to = null) {
        $params = array(
            'group_id' => $group_id
        );

        if ($date_from) {
            $params['date_from'] = $date_from;
        }

        if ($date_to) {
            $params['date_to'] = $date_to;
        }

        return $this->call('stats.get', $params);
    }

    // ========== ЗАГРУЗКА ФАЙЛОВ ==========

    // Получить сервер для загрузки фото в сообщение
    public function getMessagesUploadServer($peer_id) {
        return $this->call('photos.getMessagesUploadServer', array(
            'peer_id' => $peer_id
        ));
    }

    // Сохранить фото после загрузки
    public function saveMessagesPhoto($photo, $server, $hash) {
        return $this->call('photos.saveMessagesPhoto', array(
            'photo' => $photo,
            'server' => $server,
            'hash' => $hash
        ));
    }

    // ========== КЛАВИАТУРЫ ==========

    // Создать простую клавиатуру
    public function createKeyboard($buttons, $one_time = false, $inline = false) {
        $keyboard = array(
            'one_time' => $one_time,
            'inline' => $inline,
            'buttons' => array()
        );

        foreach ($buttons as $row) {
            $button_row = array();
            foreach ($row as $button) {
                $button_row[] = array(
                    'action' => array(
                        'type' => 'text',
                        'label' => $button
                    ),
                    'color' => 'primary'
                );
            }
            $keyboard['buttons'][] = $button_row;
        }

        return $keyboard;
    }

    // Удалить клавиатуру
    public function removeKeyboard() {
        return array(
            'buttons' => array(),
            'one_time' => true
        );
    }
}