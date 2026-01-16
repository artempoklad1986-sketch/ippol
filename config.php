<?php
// Буферизация для защиты от случайного вывода
ob_start();

// ========== ОСНОВНЫЕ НАСТРОЙКИ ==========
define('VK_TOKEN', 'vk1.a.U57Kzjjhzv7EoLwo-6RJ0LdS-bDUbXEwVndGe8OsrnYi94Za3zdgir79-cf4Ny5vV0AUY7TVLa2vLKalPH0o5M29oF7oVMrZs0sW4MEjeMFMQo8Iv1z9hpPFkGRYDbB_NYwOuWgHkUOkXwgHC8W4lFnjVUNYxEvlpkoUfXL-ekkvXjIrOFXITI54_eASPNMPfNdgn-35s_pp_onVPgXcdw');
define('VK_CONFIRMATION', '34d5d3ef');
define('VK_GROUP_ID', 196206549);
define('VK_SECRET', 'akvasbor');
define('VK_API_VERSION', '5.131');

// DeepSeek API
define('DEEPSEEK_API_KEY', 'sk-3fa2d15a42544b9dbcb3c1cb7bb81874');
define('DEEPSEEK_BASE_URL', 'https://api.deepseek.com');
define('DEEPSEEK_MODEL', 'deepseek-chat');

// Админ для уведомлений
define('ADMIN_VK_ID', 123456789); // ЗАМЕНИ НА СВОЙ ID!
define('ADMIN_VK_LINK', 'https://vk.com/akvasbor47');

// ========== КЛЮЧЕВЫЕ СЛОВА ==========
$bot_names = array('ипполит', 'ippolit', 'иполит', 'ираклий', 'irakliy', 'ираклий вазисубанович', 'irakliy vazisubanovich', 'вазисубанович', 'vazisubanovich', 'аквамен', 'aquaman', 'аквамэн', 'акваман', 'aqua man', 'посейдон', 'poseidon', 'посидон', 'аква', 'аквам', 'бот', 'bot', 'аквасбор', 'akvasb');
define('BOT_NAMES_JSON', json_encode($bot_names, JSON_UNESCAPED_UNICODE));

$critical_words = array(
    'помогите', 'помоги', 'караул', 'беда', 'срочно', 'sos', 'sos!', 
    'спасите', 'умирает', 'умирают', 'сдохла', 'сдохли', 'погибла', 'погибли',
    'что делать', 'как быть', 'не знаю что делать', 'паника'
);
define('CRITICAL_WORDS_JSON', json_encode($critical_words, JSON_UNESCAPED_UNICODE));

$question_words = array(
    'помоги', 'помогите', 'подскажи', 'подскажите', 'посоветуй', 'посоветуйте',
    'объясни', 'расскажи', 'скажи', 'как', 'почему', 'зачем', 'когда', 'где',
    'сколько', 'можно ли', 'нужно ли', 'стоит ли', 'что делать', 'что думаешь',
    'твое мнение', 'как считаешь', 'правильно ли', 'нормально ли'
);
define('QUESTION_WORDS_JSON', json_encode($question_words, JSON_UNESCAPED_UNICODE));

$aqua_keywords = array(
    'вода', 'параметры', 'ph', 'gh', 'kh', 'аммиак', 'аммоний', 'нитрит', 'нитрат',
    'тест', 'тесты', 'температура', 'градус', 'зеленая', 'зеленеет', 'мутная', 'мутнеет',
    'белая', 'желтая', 'пахнет', 'воняет', 'пена', 'пленка', 'подмена', 'замена',
    'рыба', 'рыбка', 'рыбки', 'рыб', 'гуппи', 'меченосец', 'моллинезия', 'данио',
    'барбус', 'неон', 'скалярия', 'гурами', 'петушок', 'золотая', 'сом', 'анциструс',
    'коридорас', 'цихлида', 'дискус', 'тетра', 'расбора', 'болеет', 'болеют',
    'плавает', 'лежит', 'на дне', 'задыхается', 'чешется', 'не ест', 'вялая',
    'агрессивная', 'гоняет', 'бьет', 'икра', 'мальки', 'нерест',
    'растения', 'растение', 'трава', 'водоросли', 'нитчатка', 'черная борода',
    'желтеют', 'гниют', 'тают', 'не растут', 'удобрения', 'co2', 'углекислота',
    'свет', 'освещение', 'лампа', 'анубиас', 'криптокорина', 'валлиснерия',
    'роголистник', 'элодея', 'яванский мох',
    'фильтр', 'фильтрация', 'помпа', 'компрессор', 'аэрация', 'обогреватель',
    'терморегулятор', 'термометр', 'светильник', 'таймер', 'грунт', 'субстрат',
    'декор', 'коряга', 'камень', 'грот',
    'улитка', 'улитки', 'ампулярия', 'катушка', 'физа', 'мелания', 'хелена',
    'креветка', 'креветки', 'вишня', 'амано', 'черри', 'рак', 'краб',
    'запуск', 'новый аквариум', 'азотный цикл', 'цикл', 'бактерии', 'стартер',
    'когда запускать', 'когда заселять',
    'аквариум', 'акву', 'банка', 'литров', 'объем', 'совместимость', 'уживутся',
    'корм', 'кормить', 'кормление', 'хлопья', 'гранулы', 'живой корм', 'мотыль'
);
define('AQUA_KEYWORDS_JSON', json_encode($aqua_keywords, JSON_UNESCAPED_UNICODE));

$mat_words = array(
    'хуй', 'хуя', 'хуе', 'хую', 'хуем', 'хуи', 'хуёв', 'хуев', 'хуйня',
    'пизд', 'пизда', 'пиздец', 'пиздеж', 'ебать', 'ебан', 'ебал', 'ебу', 
    'ебет', 'ебут', 'ебёт', 'ебаный', 'ебучий', 'сука', 'суки', 'блять', 
    'блядь', 'бля', 'мудак', 'мудила', 'говно', 'говна', 'хер', 'херня', 
    'пидор', 'пидар', 'пидорас', 'ублюдок', 'дебил', 'долбоеб', 'долбоёб',
    'идиот', 'тупой', 'дурак', 'кретин', 'даун', 'уебан', 'уебок'
);
define('MAT_WORDS_JSON', json_encode($mat_words, JSON_UNESCAPED_UNICODE));

// ========== НАСТРОЙКИ ПОВЕДЕНИЯ ==========
define('MAX_WARNINGS', 3);
define('BAN_TIME', 3600);
define('CONTEXT_MESSAGES', 15);
define('CONTEXT_LIFETIME', 7200);
define('CACHE_LIFETIME', 86400);

// Настройки AI
define('AI_TEMPERATURE', 0.85);
define('AI_MAX_TOKENS', 600);
define('AI_TOP_P', 0.95);

// Настройки новостей дня
define('DAILY_TASK_COOLDOWN_DEFAULT', 5);
define('DAILY_TASK_ENABLED_DEFAULT', true);
define('DAILY_TASK_CHANCE_DEFAULT', 0.3);
define('DAILY_TASK_PREFIX', "📰 Новость дня от АкваСБОР:\n");

// ========== ПУТИ К ФАЙЛАМ ==========
define('DB_PATH', __DIR__ . '/data2/');
define('USERS_DB', DB_PATH . 'users.json');
define('WARNINGS_DB', DB_PATH . 'warnings.json');
define('LOGS_DB', DB_PATH . 'logs.json');
define('CONTEXT_DB', DB_PATH . 'context.json');
define('CACHE_DB', DB_PATH . 'cache.json');
define('BLACKLIST_DB', DB_PATH . 'blacklist.json');
define('WHITELIST_DB', DB_PATH . 'whitelist.json');
define('KNOWLEDGE_DB', DB_PATH . 'knowledge.json');
define('SUSPICIOUS_DB', DB_PATH . 'suspicious.json');
define('PROCESSED_EVENTS_DB', DB_PATH . 'processed_events.json');
define('PROCESSED_MESSAGES_DB', DB_PATH . 'processed_messages.json');
define('SETTINGS_DB', DB_PATH . 'settings.json');
define('DAILY_TASKS_DB', DB_PATH . 'daily_tasks.json');

// ========== СОЗДАНИЕ СТРУКТУРЫ ==========
if (!file_exists(DB_PATH)) {
    @mkdir(DB_PATH, 0755, true);
}

if (!is_writable(DB_PATH)) {
    @chmod(DB_PATH, 0755);
}

$files = array(
    USERS_DB, WARNINGS_DB, LOGS_DB, CONTEXT_DB, CACHE_DB, 
    BLACKLIST_DB, WHITELIST_DB, KNOWLEDGE_DB, SUSPICIOUS_DB,
    PROCESSED_EVENTS_DB, PROCESSED_MESSAGES_DB, SETTINGS_DB, DAILY_TASKS_DB
);

foreach ($files as $file) {
    if (!file_exists($file)) {
        @file_put_contents($file, '{}');
        @chmod($file, 0666);
    }
}

// ========== ФУНКЦИИ-ХЕЛПЕРЫ ==========
function getBotNames() {
    return json_decode(BOT_NAMES_JSON, true);
}

function getCriticalWords() {
    return json_decode(CRITICAL_WORDS_JSON, true);
}

function getQuestionWords() {
    return json_decode(QUESTION_WORDS_JSON, true);
}

function getAquaKeywords() {
    return json_decode(AQUA_KEYWORDS_JSON, true);
}

function getMatWords() {
    return json_decode(MAT_WORDS_JSON, true);
}

function hasCriticalWord($text) {
    $text_lower = mb_strtolower($text, 'UTF-8');
    foreach (getCriticalWords() as $word) {
        if (mb_stripos($text_lower, $word) !== false) {
            return true;
        }
    }
    return false;
}

function calculateRelevance($text) {
    $text_lower = mb_strtolower($text, 'UTF-8');
    $score = 0;

    foreach (getBotNames() as $name) {
        if (mb_stripos($text_lower, $name) !== false) {
            $score += 100;
            break;
        }
    }

    foreach (getCriticalWords() as $word) {
        if (mb_stripos($text_lower, $word) !== false) {
            $score += 50;
            break;
        }
    }

    foreach (getQuestionWords() as $word) {
        if (mb_stripos($text_lower, $word) !== false) {
            $score += 20;
            break;
        }
    }

    $aqua_count = 0;
    foreach (getAquaKeywords() as $word) {
        if (mb_stripos($text_lower, $word) !== false) {
            $aqua_count++;
            if ($aqua_count >= 5) break;
        }
    }
    $score += ($aqua_count * 10);

    if (mb_strpos($text, '?') !== false) {
        $score += 5;
    }

    if (mb_strpos($text, '!') !== false) {
        $score += 3;
    }

    return $score;
}

// Очищаем буфер
ob_end_clean();