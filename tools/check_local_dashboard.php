<?php
/**
 * CLI integration checks for the local standalone dashboard.
 *
 * Run: C:\xampp\php\php.exe tools\check_local_dashboard.php
 *
 * All HTTP requests target the fixed localhost URL and never follow redirects.
 * Only a temporary account and its own question, idea, and notification are
 * created. They are deleted in finally, including when a check fails. No email,
 * Telegram, registration, verification, reset, or history action is submitted.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/vendor/autoload.php';
$application = require dirname(__DIR__) . '/bootstrap/app.php';
$application->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

final class LocalDashboardCheckFailure extends RuntimeException {}

const LOCAL_DASHBOARD_URL = 'http://localhost/darkquora';

$passed = 0;
$failed = false;
$user_id = null;
$other_user_id = null;
$username = null;
$conn = null;
$cookie_file = null;
$upload_file = null;
$email = null;
$stage = 'initialization';

function local_dashboard_assert(bool $condition, string $description): void
{
    global $passed, $stage;
    $stage = $description;
    if (!$condition) {
        throw new LocalDashboardCheckFailure($description);
    }
    $passed++;
    echo 'PASS ' . $description . "\n";
}

/** Return response metadata without ever printing response bodies/cookies. */
function local_dashboard_request(string $path, ?array $form = null): array
{
    global $cookie_file;
    if ($path !== '' && (!str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\'))) {
        throw new LocalDashboardCheckFailure('HTTP requests must use a fixed local application path');
    }
    $headers = [];
    $handle = curl_init(LOCAL_DASHBOARD_URL . $path);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_PROXY => '',
        CURLOPT_COOKIEFILE => $cookie_file,
        CURLOPT_COOKIEJAR => $cookie_file,
        CURLOPT_USERAGENT => 'QuesviLocalDashboardCheck/1.0',
        CURLOPT_HTTPHEADER => ['Accept: ' . (preg_match('#/(?:notifications_poll|feed_poll|feed_questions_more|trading_ideas_feed)(?:\?|$)#', $path) ? 'application/json' : 'text/html')],
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
            $length = strlen($line);
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
            return $length;
        },
    ]);
    if ($form !== null) {
        curl_setopt($handle, CURLOPT_POST, true);
        $hasFile = count(array_filter($form, fn ($value) => $value instanceof CURLFile)) > 0;
        curl_setopt($handle, CURLOPT_POSTFIELDS, $hasFile ? $form : http_build_query($form));
    }
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    // Explicit flush ensures a new handle reads the regenerated login cookie.
    curl_setopt($handle, CURLOPT_COOKIELIST, 'FLUSH');
    curl_close($handle);
    if ($body === false || $status === 0) {
        throw new LocalDashboardCheckFailure('Local HTTP request completed without a transport error');
    }
    return ['status' => $status, 'headers' => $headers, 'body' => $body];
}

function local_dashboard_redirects(array $response, string $suffix): bool
{
    return in_array($response['status'], [301, 302, 303, 307, 308], true)
        && str_ends_with((string) parse_url($response['headers']['location'] ?? '', PHP_URL_PATH), $suffix);
}

function local_dashboard_csrf(string $html): string
{
    if (!preg_match('/name="(?:_token|csrf_token)"\s+value="([^"]+)"/', $html, $match)) {
        throw new LocalDashboardCheckFailure('A rendered form contains a CSRF token');
    }
    return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Check rendered local links/forms/assets and literal JavaScript fetch URLs. */
function local_dashboard_clean_references(string $content, string $description): void
{
    preg_match_all('/\b(?:href|src|action)\s*=\s*([\'\"])(.*?)\1/is', $content, $attributes);
    preg_match_all('/\bfetch\s*\(\s*([\'\"`])(.*?)\1/s', $content, $fetches);
    foreach (array_merge($attributes[2], $fetches[2]) as $reference) {
        $reference = html_entity_decode(trim($reference), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($reference === '' || preg_match('/^(?:#|data:|javascript:|mailto:|tel:)/i', $reference)) {
            continue;
        }
        $parts = parse_url($reference);
        if ($parts === false || (isset($parts['host']) && !in_array(strtolower($parts['host']), ['localhost', '127.0.0.1'], true))) {
            continue;
        }
        $path = rawurldecode($parts['path'] ?? '');
        if (preg_match('#(?:^|/)dashboard(?:/|$)|\.php(?:/|$)#i', $path) || str_starts_with($path, '../')) {
            throw new LocalDashboardCheckFailure($description);
        }
    }
    local_dashboard_assert(true, $description);
}

function local_dashboard_json(array $response, int $expected_status, array $keys, string $description): array
{
    $data = json_decode($response['body'], true);
    local_dashboard_assert(
        $response['status'] === $expected_status
        && str_contains(strtolower($response['headers']['content-type'] ?? ''), 'application/json')
        && is_array($data)
        && !array_diff($keys, array_keys($data)),
        $description
    );
    return $data;
}

try {
    if (!extension_loaded('curl') || !extension_loaded('pdo_mysql')) {
        throw new LocalDashboardCheckFailure('PHP cURL and PDO MySQL extensions are available');
    }
    $cookie_file = tempnam(sys_get_temp_dir(), 'quesvi-check-');
    if ($cookie_file === false) {
        throw new LocalDashboardCheckFailure('A temporary cookie jar can be created');
    }

    $response = local_dashboard_request('');
    if (local_dashboard_redirects($response, '/darkquora/')) {
        $response = local_dashboard_request('/');
    }
    local_dashboard_assert(local_dashboard_redirects($response, '/login'), 'Bare application root ultimately opens clean login');
    $response = local_dashboard_request('/');
    local_dashboard_assert(local_dashboard_redirects($response, '/login'), 'Unauthenticated root opens login');
    $response = local_dashboard_request('/home');
    local_dashboard_assert(local_dashboard_redirects($response, '/login'), 'Dashboard requires authentication');
    foreach (['feed_home', 'questions', 'trading_ideas', 'question_view'] as $fragment) {
        $response = local_dashboard_request('/' . $fragment);
        local_dashboard_assert(local_dashboard_redirects($response, '/login') || ($fragment === 'feed_home' && $response['status'] === 404), 'Direct ' . $fragment . ' access requires authentication or is retired');
    }
    foreach (['notifications_poll', 'feed_poll', 'feed_questions_more', 'trading_ideas_feed'] as $endpoint) {
        $data = local_dashboard_json(local_dashboard_request('/' . $endpoint), 401, ['error', 'login_url'], 'Unauthenticated ' . $endpoint . ' returns JSON 401');
        local_dashboard_assert($data['login_url'] === LOCAL_DASHBOARD_URL . '/login', $endpoint . ' uses the local login URL');
    }
    $legacy_query = 'registered=1&return=%2Fhome%3Fsection%3Dfeed';
    $response = local_dashboard_request('/dashboard/login.php?' . $legacy_query);
    local_dashboard_assert($response['status'] === 308 && local_dashboard_redirects($response, '/darkquora/login') && parse_url($response['headers']['location'], PHP_URL_QUERY) === $legacy_query, 'Legacy login redirects to clean login and preserves query parameters');
    $response = local_dashboard_request('/dashboard/login.php', ['_token' => 'legacy-check-only', 'email' => 'legacy-check@example.invalid', 'password' => 'not-a-real-password']);
    local_dashboard_assert($response['status'] === 308 && local_dashboard_redirects($response, '/darkquora/login'), 'Legacy POST login uses a method-preserving 308 redirect');
    foreach (['signup', 'forgot', 'reset', 'verify'] as $auth_page) {
        $response = local_dashboard_request('/' . $auth_page);
        local_dashboard_assert($response['status'] === 200 && str_contains($response['body'], '<!doctype html>'), 'Clean ' . $auth_page . ' route renders');
        local_dashboard_clean_references($response['body'], $auth_page . ' links and forms use clean public URLs');
    }

    $stage = 'temporary verified account setup';
    $conn = $application->make('db')->connection();
    $suffix = bin2hex(random_bytes(8));
    $username = 'local_check_' . $suffix;
    $email = $username . '@example.invalid';
    $password = bin2hex(random_bytes(24));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $user_id = (int) $conn->table('users')->insertGetId(['username' => $username, 'email' => $email, 'password' => $hash, 'email_verified_at' => now(), 'created_at' => now()]);
    $other_user_id = (int) $conn->table('users')->insertGetId(['username' => $username . '_other', 'email' => $username . '_other@example.invalid', 'password' => $hash, 'email_verified_at' => now(), 'created_at' => now()]);
    $upload_file = tempnam(sys_get_temp_dir(), 'quesvi-image-');
    file_put_contents($upload_file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII='));

    $login = local_dashboard_request('/login');
    local_dashboard_assert($login['status'] === 200 && str_contains($login['body'], 'id="login-email"'), 'Login form renders');
    local_dashboard_clean_references($login['body'], 'Login links, forms, and assets use clean public URLs');
    $csrf = local_dashboard_csrf($login['body']);
    $response = local_dashboard_request('/login', ['_token' => $csrf, 'email' => $username, 'password' => 'incorrect-' . $password]);
    local_dashboard_assert(local_dashboard_redirects($response, '/login'), 'Incorrect password is rejected');
    $response = local_dashboard_request('/login');
    local_dashboard_assert($response['status'] === 200 && str_contains($response['body'], 'Invalid email or password.'), 'Invalid login error is displayed from the Laravel session');
    local_dashboard_assert(local_dashboard_redirects(local_dashboard_request('/home'), '/login'), 'Failed login does not create an authenticated session');
    $login = local_dashboard_request('/login');
    $csrf = local_dashboard_csrf($login['body']);
    $response = local_dashboard_request('/login', ['_token' => $csrf, 'email' => $username, 'password' => $password]);
    local_dashboard_assert(local_dashboard_redirects($response, 'home'), 'Correct password creates a login session');
    $homeResponse = local_dashboard_request('/home');
    $csrf = local_dashboard_csrf($homeResponse['body']);
    local_dashboard_assert(local_dashboard_redirects(local_dashboard_request('/'), '/home'), 'Authenticated root opens the dashboard');
    $legacy_home_query = 'section=questions&filter=followed';
    $response = local_dashboard_request('/dashboard/home.php?' . $legacy_home_query);
    local_dashboard_assert($response['status'] === 308 && local_dashboard_redirects($response, '/darkquora/home') && parse_url($response['headers']['location'], PHP_URL_QUERY) === $legacy_home_query, 'Legacy authenticated home redirects to clean home and preserves its query');
    $response = local_dashboard_request('/dashboard/');
    $legacy_directory_path = (string) parse_url($response['headers']['location'] ?? '', PHP_URL_PATH);
    local_dashboard_assert(in_array($response['status'], [302, 308], true) && in_array($legacy_directory_path, ['/darkquora', '/darkquora/', '/darkquora/home'], true), 'Legacy dashboard directory redirects to a clean application URL');

    $sections = [
        'feed' => 'Communities to Follow',
        'communities' => 'Member Communities',
        'ideas' => 'id="idea-composer"',
        'questions' => 'id="question-composer"',
        'settings' => 'id="settings-username"',
        'connect-telegram' => 'id="channel"',
    ];
    foreach ($sections as $section => $marker) {
        $response = local_dashboard_request('/home?section=' . $section);
        local_dashboard_assert(
            $response['status'] === 200 && str_contains($response['body'], $marker)
            && !preg_match('/(?:Fatal error|Parse error|Warning|Notice):/', $response['body'])
            && !str_contains($response['body'], 'This page could not be loaded'),
            'Authenticated ' . $section . ' section renders'
        );
        local_dashboard_clean_references($response['body'], $section . ' links, forms, assets, and fetches use clean public URLs');
        if ($section === 'ideas') {
            $csrf = local_dashboard_csrf($response['body']);
        }
        if ($section === 'feed') {
            local_dashboard_assert(!str_contains($response['body'], 'feed-articles') && !str_contains($response['body'], 'all-posts'), 'Feed contains no retired blog section or link');
        }
    }
    $response = local_dashboard_request('/communities');
    local_dashboard_assert($response['status'] === 200 && str_contains($response['body'], 'Member Communities'), 'Clean communities route renders its index');
    local_dashboard_clean_references($response['body'], 'Communities index uses clean public URLs');

    foreach ([
        'feed_poll' => ['telegram_html'],
        'feed_questions_more' => ['html'],
        'trading_ideas_feed' => ['html', 'has_more'],
    ] as $endpoint => $keys) {
        $data = local_dashboard_json(local_dashboard_request('/' . $endpoint), 200, $keys, 'Authenticated ' . $endpoint . ' returns valid JSON');
        local_dashboard_assert(!isset($data['error']), $endpoint . ' reports success');
        foreach (['html', 'telegram_html'] as $html_key) {
            if (isset($data[$html_key]) && is_string($data[$html_key])) {
                local_dashboard_clean_references($data[$html_key], $endpoint . ' HTML uses clean public URLs');
            }
        }
    }

    // Exercise notification writes only for the temporary account.
    $stage = 'temporary notification setup';
    $title = 'Local integration check';
    $body = 'Temporary test notification';
    $notification_id = (int) $conn->table('notifications')->insertGetId(['user_id' => $user_id, 'title' => $title, 'body' => $body, 'created_at' => now()]);
    $data = local_dashboard_json(local_dashboard_request('/notifications_poll'), 200, ['unread', 'items'], 'Notifications poll returns unread items');
    local_dashboard_assert($data['unread'] === 1 && count($data['items']) === 1, 'Notifications are scoped to the temporary account');
    $response = local_dashboard_request('/notifications_poll', ['action' => 'mark_read', 'ids' => [$notification_id], '_token' => 'invalid']);
    local_dashboard_assert($response['status'] === 419, 'Notification write rejects invalid Laravel CSRF');
    $data = local_dashboard_json(local_dashboard_request('/notifications_poll', ['action' => 'mark_read', 'ids' => [$notification_id], '_token' => $csrf]), 200, ['unread', 'items'], 'Notification can be marked read');
    local_dashboard_assert($data['unread'] === 0, 'Notification read state is saved');
    $response = local_dashboard_request('/notifications');
    local_dashboard_assert($response['status'] === 200 && str_contains($response['body'], 'id="notifications-list"'), 'Notifications page renders');
    local_dashboard_clean_references($response['body'], 'Notifications page uses clean public URLs');

    // Both submissions are local DB writes and have no email/Telegram hooks.
    $question_title = 'Local integration question ' . $suffix;
    $response = local_dashboard_request('/questions_post', ['_token' => $csrf, 'title' => $question_title, 'media[0]' => new CURLFile($upload_file, 'image/png', 'integration.png')]);
    local_dashboard_assert(local_dashboard_redirects($response, 'home'), 'Question submission redirects successfully');
    $question = $conn->table('questions')->where('user_id', $user_id)->where('title', $question_title)->first();
    local_dashboard_assert(!empty($question->id), 'Question submission is persisted');
    local_dashboard_assert(count(json_decode($question->media_json, true) ?: []) === 1, 'Question PNG attachment is stored');
    $response = local_dashboard_request('/home?section=question&id=' . (int) $question->id);
    local_dashboard_assert($response['status'] === 200 && str_contains($response['body'], $question_title), 'Saved question detail renders');
    local_dashboard_clean_references($response['body'], 'Saved question links and forms use clean public URLs');

    $idea_title = 'Local integration idea ' . $suffix;
    $response = local_dashboard_request('/trading_ideas_post', ['_token' => $csrf, 'title' => $idea_title, 'content' => '<p>Temporary local integration content.</p>', 'media[0]' => new CURLFile($upload_file, 'image/png', 'integration.png')]);
    local_dashboard_assert(local_dashboard_redirects($response, 'home'), 'Trading idea submission redirects successfully');
    $idea = $conn->table('trading_ideas')->where('user_id', $user_id)->where('title', $idea_title)->first();
    local_dashboard_assert(!empty($idea->id), 'Trading idea submission is persisted');
    local_dashboard_assert(count(json_decode($idea->media_json, true) ?: []) === 1, 'Trading idea PNG attachment is stored');
    $response = local_dashboard_request('/home?section=idea&id=' . (int) $idea->id);
    local_dashboard_assert($response['status'] === 200 && str_contains($response['body'], $idea_title), 'Saved trading idea detail renders');
    local_dashboard_clean_references($response['body'], 'Saved trading idea links and forms use clean public URLs');

    $edited_question_title = $question_title . ' edited';
    $response = local_dashboard_request('/question_update', ['_token' => $csrf, 'question_id' => $question->id, 'title' => $edited_question_title]);
    local_dashboard_assert(local_dashboard_redirects($response, '/home') && $conn->table('questions')->where('id', $question->id)->value('title') === $edited_question_title, 'Own question can be edited and persisted');
    $response = local_dashboard_request('/question_update', ['_token' => $csrf, 'question_id' => $question->id, 'title' => 'Repeated edit must fail']);
    local_dashboard_assert($response['status'] === 403 && $conn->table('questions')->where('id', $question->id)->value('title') === $edited_question_title, 'Question edit-once rule is enforced');
    $response = local_dashboard_request('/idea_update', ['_token' => $csrf, 'idea_id' => $idea->id, 'title' => $idea_title . ' edited', 'content' => '<p>Edited integration content.</p>']);
    local_dashboard_assert(local_dashboard_redirects($response, '/home') && (int) $conn->table('trading_ideas')->where('id', $idea->id)->value('edited_once') === 1, 'Own trading idea edit is persisted');
    $response = local_dashboard_request('/trading_ideas_like', ['_token' => $csrf, 'idea_id' => $idea->id]);
    local_dashboard_assert(local_dashboard_redirects($response, '/home') && $conn->table('trading_idea_likes')->where('idea_id', $idea->id)->where('user_id', $user_id)->exists(), 'Trading idea like is saved');
    $response = local_dashboard_request('/trading_ideas_comment', ['_token' => $csrf, 'idea_id' => $idea->id, 'comment_text' => 'Temporary integration comment']);
    local_dashboard_assert(local_dashboard_redirects($response, '/home') && $conn->table('trading_idea_comments')->where('idea_id', $idea->id)->where('user_id', $user_id)->exists(), 'Trading idea comment is saved');

    // Isolated second-account fixtures exercise authorization without touching imported users.
    $other_question_title = 'Other fixture question ' . $suffix;
    $other_question_id = (int) $conn->table('questions')->insertGetId(['user_id' => $other_user_id, 'title' => $other_question_title, 'body' => 'Temporary authorization fixture', 'created_at' => now()]);
    $response = local_dashboard_request('/question_update', ['_token' => $csrf, 'question_id' => $other_question_id, 'title' => 'Unauthorized edit must fail']);
    local_dashboard_assert($response['status'] === 403 && $conn->table('questions')->where('id', $other_question_id)->value('title') === $other_question_title, 'Editing another account question is denied');
    $response = local_dashboard_request('/answers_post', ['_token' => $csrf, 'question_id' => $other_question_id, 'body' => '<p>Temporary fixture answer.</p>', 'media[0]' => new CURLFile($upload_file, 'image/png', 'integration.png')]);
    $answer = $conn->table('answers')->where('question_id', $other_question_id)->where('user_id', $user_id)->first();
    local_dashboard_assert(local_dashboard_redirects($response, '/home') && $answer && count(json_decode($answer->media_json, true) ?: []) === 1, 'Answer and PNG attachment are saved');
    $other_notification_id = (int) $conn->table('notifications')->insertGetId(['user_id' => $other_user_id, 'title' => 'Other fixture notification', 'body' => 'Temporary scope fixture', 'created_at' => now()]);
    local_dashboard_json(local_dashboard_request('/notifications_poll', ['_token' => $csrf, 'action' => 'mark_read', 'ids' => [$other_notification_id]]), 200, ['unread', 'items'], 'Notification scope request is processed');
    local_dashboard_assert((int) $conn->table('notifications')->where('id', $other_notification_id)->value('is_read') === 0, 'Another account notification cannot be marked read');

    $updated_username = $username . '_updated';
    $response = local_dashboard_request('/settings', ['_token' => $csrf, 'username' => $updated_username, 'email' => $email, 'profile_image' => new CURLFile($upload_file, 'image/png', 'integration.png')]);
    $updated_user = $conn->table('users')->where('id', $user_id)->first();
    local_dashboard_assert(local_dashboard_redirects($response, '/home') && $updated_user->username === $updated_username && !empty($updated_user->profile_image), 'Settings username and avatar are persisted');
    $avatar_path = (string) parse_url($updated_user->profile_image, PHP_URL_PATH);
    local_dashboard_assert(str_starts_with($avatar_path, '/darkquora/assets/uploads/avatars/'), 'Uploaded avatar uses a canonical application URL');
    $response = local_dashboard_request(substr($avatar_path, strlen('/darkquora')));
    local_dashboard_assert($response['status'] === 200 && str_contains($response['headers']['content-type'] ?? '', 'image/png'), 'Saved avatar loads over HTTP');

    foreach ([
        '/dashboard.css' => 'text/css',
        '/assets/css/app.css' => 'text/css',
        '/assets/vendor/bootstrap-icons/bootstrap-icons.css' => 'text/css',
        '/assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff2' => 'font',
        '/assets/img/giantpips_logo.png' => 'image/png',
        '/images/profile.png' => 'image/png',
        '/media.js' => 'javascript',
        '/telegram-posts.js' => 'javascript',
        '/assets/css/responsive.css' => 'text/css',
        '/assets/js/app.js' => 'javascript',
    ] as $asset => $type) {
        $response = local_dashboard_request($asset);
        local_dashboard_assert($response['status'] === 200 && strlen($response['body']) > 20 && str_contains(strtolower($response['headers']['content-type'] ?? ''), $type), 'Asset loads: ' . $asset);
        if ($type === 'javascript') {
            local_dashboard_clean_references($response['body'], $asset . ' fetches use clean public URLs');
        }
    }
    foreach (['/config/config.php', '/database/quesvi.sql', '/tools/check_local_dashboard.php'] as $private_path) {
        local_dashboard_assert(in_array(local_dashboard_request($private_path)['status'], [403, 404], true), 'Private path is blocked: ' . $private_path);
    }
    local_dashboard_assert(local_dashboard_request('/all-posts')['status'] === 404, 'Retired blog route is unavailable');

    local_dashboard_assert(local_dashboard_redirects(local_dashboard_request('/logout', ['_token' => $csrf]), '/login'), 'POST logout returns to login');
    local_dashboard_assert(local_dashboard_redirects(local_dashboard_request('/home'), '/login'), 'Logged-out dashboard access is denied');
    local_dashboard_json(local_dashboard_request('/notifications_poll'), 401, ['error', 'login_url'], 'Logged-out JSON access is denied');
    $stage = 'logout session cleanup';
    $remaining = $conn->table('user_sessions')->where('user_id', $user_id)->count();
    local_dashboard_assert($remaining === 0, 'Logout removes its database session');
} catch (Throwable $error) {
    $failed = true;
    $description = $error instanceof LocalDashboardCheckFailure ? $error->getMessage() : $stage . ' (' . get_class($error) . ')';
    fwrite(STDERR, 'FAIL ' . $description . "\n");
} finally {
    if ($conn !== null && $user_id !== null) {
        try {
            // Collect fixture uploads before cascade deletion removes their URLs.
            $urls = [];
            $upload_cleanup_failed = false;
            foreach (['questions', 'answers', 'trading_ideas'] as $uploadTable) {
                foreach ($conn->table($uploadTable)->where('user_id', $user_id)->pluck('media_json') as $json) {
                    foreach (json_decode($json ?? '', true) ?: [] as $attachment) {
                        $urls[] = $attachment['url'] ?? '';
                    }
                }
            }
            $urls[] = $conn->table('users')->where('id', $user_id)->value('profile_image');
            foreach ($urls as $url) {
                $path = (string) parse_url($url ?? '', PHP_URL_PATH);
                if (!preg_match('#^/darkquora/assets/uploads/(questions|answers|trading_ideas|avatars)/([a-z_]+)_'.(int)$user_id.'_[a-f0-9]+\.(?:png|jpg|gif|webp|mp4|webm|ogg)$#D', $path, $uploadMatch) || $uploadMatch[1] !== $uploadMatch[2]) {
                    continue;
                }
                $file = public_path(substr($path, strlen('/darkquora/')));
                $resolved = realpath($file);
                $uploadRoot = realpath(public_path('assets/uploads'));
                if ($resolved && $uploadRoot && str_starts_with(strtolower(str_replace('\\', '/', $resolved)), strtolower(str_replace('\\', '/', $uploadRoot)) . '/') && !is_link($file) && !unlink($file)) {
                    $upload_cleanup_failed = true;
                }
            }
            $conn->table('users')->where('id', $user_id)->where('email', $email)->delete();
            if ($other_user_id !== null) {
                $conn->table('users')->where('id', $other_user_id)->where('email', $username . '_other@example.invalid')->delete();
            }
            foreach (['users' => 'id', 'questions' => 'user_id', 'trading_ideas' => 'user_id', 'notifications' => 'user_id', 'user_sessions' => 'user_id'] as $table => $column) {
                $remaining = $conn->table($table)->where($column, $user_id)->count();
                if ($remaining !== 0) {
                    throw new RuntimeException('Temporary records remain.');
                }
                if ($other_user_id !== null && $conn->table($table)->where($column, $other_user_id)->exists()) {
                    throw new RuntimeException('Secondary temporary records remain.');
                }
            }
            if ($upload_cleanup_failed) {
                throw new RuntimeException('Temporary upload cleanup failed.');
            }
            echo "PASS Temporary account and dependent test records removed\n";
        } catch (Throwable $cleanup_error) {
            $failed = true;
            fwrite(STDERR, "FAIL Temporary database record cleanup\n");
        }
    }
    if (is_string($cookie_file) && is_file($cookie_file) && !unlink($cookie_file)) {
        $failed = true;
        fwrite(STDERR, "FAIL Temporary cookie jar cleanup\n");
    }
    if (is_string($upload_file) && is_file($upload_file) && !unlink($upload_file)) {
        $failed = true;
        fwrite(STDERR, "FAIL Temporary PNG fixture cleanup\n");
    }
}
echo ($failed ? 'FAILED' : 'PASSED') . ': ' . $passed . " integration checks.\n";
exit($failed ? 1 : 0);
