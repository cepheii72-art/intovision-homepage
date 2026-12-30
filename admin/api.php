<?php
/**
 * 인트로비전(INTROVISION) PHP 관리자 API (Cafe24 웹호스팅용)
 * - data/portfolio.json, data/config.json 원자적 읽기/쓰기
 * - assets/images/ 이미지 업로드(검증 및 GD 리사이즈)
 * - 세션 기반 로그인 + CSRF 토큰 보호
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// 설정 로드
$authConfigFile = __DIR__ . '/auth_config.php';
$authExampleFile = __DIR__ . '/auth_config.example.php';

if (!file_exists($authConfigFile)) {
    http_response_code(503);
    echo json_encode(array(
        'error' => 'admin/auth_config.php 파일이 없습니다. auth_config.example.php를 복사해 비밀번호를 설정하세요.'
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

$cfg = require $authConfigFile;
if (!is_array($cfg)) {
    http_response_code(500);
    echo json_encode(array('error' => '설정 파일 형식이 올바르지 않습니다.'), JSON_UNESCAPED_UNICODE);
    exit;
}

$sessionLifetime = isset($cfg['session_lifetime']) ? (int)$cfg['session_lifetime'] : 14400;
$maxUploadBytes = (isset($cfg['max_upload_mb']) ? (int)$cfg['max_upload_mb'] : 10) * 1024 * 1024;
$maxImageWidth = isset($cfg['max_image_width']) ? (int)$cfg['max_image_width'] : 1600;
$imageQuality = isset($cfg['image_quality']) ? (int)$cfg['image_quality'] : 85;
$allowedExt = isset($cfg['allowed_extensions']) && is_array($cfg['allowed_extensions'])
    ? $cfg['allowed_extensions']
    : array('jpg', 'jpeg', 'png', 'webp');
$maxVideoBytes = (isset($cfg['max_video_upload_mb']) ? (int)$cfg['max_video_upload_mb'] : 30) * 1024 * 1024;
$allowedVideoExt = isset($cfg['allowed_video_extensions']) && is_array($cfg['allowed_video_extensions'])
    ? $cfg['allowed_video_extensions']
    : array('mp4', 'webm', 'mov');

// 세션 설정 (HTTPS 자동 감지)
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

session_name('IV_ADMIN_SESS');
if (version_compare(PHP_VERSION, '7.3.0', '>=')) {
    session_set_cookie_params(array(
        'lifetime' => $sessionLifetime,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
} else {
    session_set_cookie_params($sessionLifetime, '/; samesite=Lax', '', $isHttps, true);
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 경로 정의
$projectRoot = dirname(__DIR__);
$dataDir = $projectRoot . '/data';
$portfolioPath = $dataDir . '/portfolio.json';
$videosPath = $dataDir . '/videos.json';
$configPath = $dataDir . '/config.json';
$uploadDir = $projectRoot . '/assets/images';
$videoUploadDir = $projectRoot . '/assets/videos';

// 유틸리티
function json_out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function get_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        if (function_exists('random_bytes')) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
        } else {
            $_SESSION['csrf_token'] = sha1(uniqid(mt_rand(), true));
        }
    }
    return $_SESSION['csrf_token'];
}

function is_authenticated($sessionLifetime) {
    if (empty($_SESSION['iv_admin_logged_in'])) {
        return false;
    }
    $last = isset($_SESSION['iv_admin_last_active']) ? (int)$_SESSION['iv_admin_last_active'] : 0;
    if ($last > 0 && (time() - $last) > $sessionLifetime) {
        $_SESSION = array();
        session_destroy();
        return false;
    }
    $_SESSION['iv_admin_last_active'] = time();
    return true;
}

function require_auth($sessionLifetime) {
    if (!is_authenticated($sessionLifetime)) {
        json_out(array('error' => '로그인이 필요합니다.'), 401);
    }
}

function require_csrf() {
    $token = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
    if (!$token || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        json_out(array('error' => '보안 토큰(CSRF)이 유효하지 않습니다. 새로고침 후 다시 시도하세요.'), 403);
    }
}

function read_json_body() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : array();
}

function load_json_file($path, $default) {
    if (!file_exists($path)) {
        return $default;
    }
    $content = @file_get_contents($path);
    if ($content === false) {
        return $default;
    }
    $decoded = json_decode($content, true);
    return ($decoded !== null) ? $decoded : $default;
}

function save_json_atomic($path, $payload) {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $tmp = $path . '.tmp.' . uniqid('', true);
    $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        return false;
    }
    if (@file_put_contents($tmp, $encoded, LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        @copy($tmp, $path);
        @unlink($tmp);
    }
    return true;
}

function slugify_id($text) {
    $cleaned = strtolower(trim((string)$text));
    $cleaned = preg_replace('/[^a-z0-9]+/', '-', $cleaned);
    $cleaned = trim($cleaned, '-');
    $suffix = substr(md5(uniqid('', true)), 0, 6);
    return $cleaned ? ($cleaned . '-' . $suffix) : ('work-' . $suffix);
}

function verify_admin_password($input, $configured) {
    $configured = (string)$configured;
    if ($configured === '' || $configured === 'CHANGE_THIS_PASSWORD') {
        return false;
    }
    // bcrypt/argon2 해시 형식이면 password_verify 사용
    $info = password_get_info($configured);
    if (!empty($info['algo'])) {
        return password_verify((string)$input, $configured);
    }
    // 평문 설정 fallback (타이밍 공격 방지)
    return hash_equals($configured, (string)$input);
}

function resize_and_save_image($tmpFile, $destPath, $ext, $maxWidth, $quality) {
    if (!extension_loaded('gd')) {
        return @move_uploaded_file($tmpFile, $destPath);
    }
    $info = @getimagesize($tmpFile);
    if (!$info) {
        return false;
    }
    $w = (int)$info[0];
    $h = (int)$info[1];
    $mime = isset($info['mime']) ? $info['mime'] : '';

    $src = null;
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $src = @imagecreatefromjpeg($tmpFile);
    } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
        $src = @imagecreatefrompng($tmpFile);
    } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $src = @imagecreatefromwebp($tmpFile);
    }

    if (!$src) {
        return @move_uploaded_file($tmpFile, $destPath);
    }

    // EXIF 회전 보정 (JPEG)
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmpFile);
        if (!empty($exif['Orientation'])) {
            switch ((int)$exif['Orientation']) {
                case 3: $src = imagerotate($src, 180, 0); break;
                case 6: $src = imagerotate($src, -90, 0); break;
                case 8: $src = imagerotate($src, 90, 0); break;
            }
            $w = imagesx($src);
            $h = imagesy($src);
        }
    }

    $dst = $src;
    if ($maxWidth > 0 && $w > $maxWidth) {
        $newH = (int)round($h * ($maxWidth / $w));
        $resized = imagecreatetruecolor($maxWidth, $newH);
        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
        }
        imagecopyresampled($resized, $src, 0, 0, 0, 0, $maxWidth, $newH, $w, $h);
        imagedestroy($src);
        $dst = $resized;
    }

    $ok = false;
    if ($ext === 'png' && function_exists('imagepng')) {
        $ok = imagepng($dst, $destPath, 6);
    } elseif ($ext === 'webp' && function_exists('imagewebp')) {
        $ok = imagewebp($dst, $destPath, $quality);
    } else {
        $ok = imagejpeg($dst, $destPath, $quality);
    }
    imagedestroy($dst);
    return $ok;
}

// 라우팅
$action = isset($_GET['action']) ? trim($_GET['action']) : '';

// 1. 로그인 상태 확인
if ($action === 'me') {
    $loggedIn = is_authenticated($sessionLifetime);
    json_out(array(
        'authenticated' => $loggedIn,
        'csrfToken' => get_csrf_token(),
        'configured' => isset($cfg['admin_password']) && $cfg['admin_password'] !== 'CHANGE_THIS_PASSWORD',
    ));
}

// 2. 로그인
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = read_json_body();
    $password = isset($body['password']) ? $body['password'] : '';
    $configured = isset($cfg['admin_password']) ? $cfg['admin_password'] : '';

    if ($configured === '' || $configured === 'CHANGE_THIS_PASSWORD') {
        json_out(array('error' => 'admin/auth_config.php의 기본 비밀번호를 먼저 변경해 주세요.'), 403);
    }

    if (!verify_admin_password($password, $configured)) {
        // 간단한 브루트포스 지연
        usleep(400000);
        json_out(array('error' => '비밀번호가 올바르지 않습니다.'), 401);
    }

    session_regenerate_id(true);
    $_SESSION['iv_admin_logged_in'] = true;
    $_SESSION['iv_admin_last_active'] = time();
    json_out(array(
        'ok' => true,
        'csrfToken' => get_csrf_token(),
    ));
}

// 3. 로그아웃
if ($action === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION = array();
    session_destroy();
    json_out(array('ok' => true));
}

// 이하 모든 액션은 인증 필수
require_auth($sessionLifetime);

// 4. 설정 조회
if ($action === 'config' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    json_out(load_json_file($configPath, new stdClass()));
}

// 5. 설정 저장
if ($action === 'config_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    if (!is_array($body)) {
        json_out(array('error' => '유효한 JSON 데이터가 아닙니다.'), 400);
    }
    if (!save_json_atomic($configPath, $body)) {
        json_out(array('error' => 'data/config.json 저장에 실패했습니다. 쓰기 권한을 확인하세요.'), 500);
    }
    json_out($body);
}

// 6. 포트폴리오 목록 조회
if ($action === 'portfolio' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $items = load_json_file($portfolioPath, array());
    if (!is_array($items)) $items = array();
    usort($items, function ($a, $b) {
        $oa = isset($a['order']) ? (int)$a['order'] : 9999;
        $ob = isset($b['order']) ? (int)$b['order'] : 9999;
        return $oa - $ob;
    });
    json_out(array_values($items));
}

// 7. 포트폴리오 추가
if ($action === 'portfolio_create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    $items = load_json_file($portfolioPath, array());
    if (!is_array($items)) $items = array();

    $title = isset($body['title']) ? trim((string)$body['title']) : '';
    if ($title === '') {
        json_out(array('error' => '프로젝트 제목을 입력해 주세요.'), 400);
    }

    $maxOrder = 0;
    foreach ($items as $it) {
        $o = isset($it['order']) ? (int)$it['order'] : 0;
        if ($o > $maxOrder) $maxOrder = $o;
    }

    $newItem = array(
        'id' => slugify_id($title),
        'order' => $maxOrder + 1,
        'title' => $title,
        'subtitle' => isset($body['subtitle']) ? trim((string)$body['subtitle']) : '',
        'category' => isset($body['category']) ? trim((string)$body['category']) : 'EXHIBITION',
        'client' => isset($body['client']) ? trim((string)$body['client']) : '',
        'year' => isset($body['year']) ? trim((string)$body['year']) : date('Y'),
        'thumbnail' => isset($body['thumbnail']) ? trim((string)$body['thumbnail']) : '',
        'gallery' => isset($body['gallery']) && is_array($body['gallery']) ? array_values($body['gallery']) : array(),
        'summary' => isset($body['summary']) ? trim((string)$body['summary']) : '',
        'challenge' => isset($body['challenge']) ? trim((string)$body['challenge']) : '',
        'solution' => isset($body['solution']) ? trim((string)$body['solution']) : '',
        'deliverables' => isset($body['deliverables']) && is_array($body['deliverables']) ? array_values($body['deliverables']) : array(),
        'credits' => isset($body['credits']) && is_array($body['credits']) ? array_values($body['credits']) : array(),
        'videoUrl' => isset($body['videoUrl']) ? trim((string)$body['videoUrl']) : '',
        'featured' => !empty($body['featured']),
    );

    $items[] = $newItem;
    if (!save_json_atomic($portfolioPath, array_values($items))) {
        json_out(array('error' => 'data/portfolio.json 저장에 실패했습니다. 쓰기 권한을 확인하세요.'), 500);
    }
    json_out($newItem, 201);
}

// 8. 포트폴리오 수정
if ($action === 'portfolio_update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    $id = isset($body['id']) ? trim((string)$body['id']) : '';
    if ($id === '') {
        json_out(array('error' => '수정할 프로젝트 ID가 없습니다.'), 400);
    }

    $items = load_json_file($portfolioPath, array());
    if (!is_array($items)) $items = array();

    $found = false;
    foreach ($items as &$it) {
        if (isset($it['id']) && $it['id'] === $id) {
            $it['title'] = isset($body['title']) ? trim((string)$body['title']) : $it['title'];
            $it['subtitle'] = isset($body['subtitle']) ? trim((string)$body['subtitle']) : '';
            $it['category'] = isset($body['category']) ? trim((string)$body['category']) : 'EXHIBITION';
            $it['client'] = isset($body['client']) ? trim((string)$body['client']) : '';
            $it['year'] = isset($body['year']) ? trim((string)$body['year']) : '';
            $it['thumbnail'] = isset($body['thumbnail']) ? trim((string)$body['thumbnail']) : '';
            $it['gallery'] = isset($body['gallery']) && is_array($body['gallery']) ? array_values($body['gallery']) : array();
            $it['summary'] = isset($body['summary']) ? trim((string)$body['summary']) : '';
            $it['challenge'] = isset($body['challenge']) ? trim((string)$body['challenge']) : '';
            $it['solution'] = isset($body['solution']) ? trim((string)$body['solution']) : '';
            $it['deliverables'] = isset($body['deliverables']) && is_array($body['deliverables']) ? array_values($body['deliverables']) : array();
            $it['credits'] = isset($body['credits']) && is_array($body['credits']) ? array_values($body['credits']) : array();
            $it['videoUrl'] = isset($body['videoUrl']) ? trim((string)$body['videoUrl']) : '';
            $it['featured'] = !empty($body['featured']);
            $found = $it;
            break;
        }
    }
    unset($it);

    if (!$found) {
        json_out(array('error' => '해당 프로젝트를 찾을 수 없습니다.'), 404);
    }
    if (!save_json_atomic($portfolioPath, array_values($items))) {
        json_out(array('error' => 'data/portfolio.json 저장에 실패했습니다.'), 500);
    }
    json_out($found);
}

// 9. 포트폴리오 삭제
if ($action === 'portfolio_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    $id = isset($body['id']) ? trim((string)$body['id']) : '';
    $items = load_json_file($portfolioPath, array());
    if (!is_array($items)) $items = array();

    $newItems = array();
    $deleted = false;
    foreach ($items as $it) {
        if (isset($it['id']) && $it['id'] === $id) {
            $deleted = true;
            continue;
        }
        $newItems[] = $it;
    }

    if (!$deleted) {
        json_out(array('error' => '삭제할 프로젝트를 찾을 수 없습니다.'), 404);
    }

    foreach ($newItems as $idx => &$it) {
        $it['order'] = $idx + 1;
    }
    unset($it);

    if (!save_json_atomic($portfolioPath, $newItems)) {
        json_out(array('error' => 'data/portfolio.json 저장에 실패했습니다.'), 500);
    }
    json_out(array('ok' => true));
}

// 10. 순서 변경
if ($action === 'portfolio_reorder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    $ids = isset($body['ids']) && is_array($body['ids']) ? $body['ids'] : array();
    $items = load_json_file($portfolioPath, array());
    if (!is_array($items)) $items = array();

    $map = array();
    foreach ($items as $it) {
        if (isset($it['id'])) {
            $map[$it['id']] = $it;
        }
    }

    $ordered = array();
    $orderNum = 1;
    foreach ($ids as $id) {
        if (isset($map[$id])) {
            $map[$id]['order'] = $orderNum++;
            $ordered[] = $map[$id];
            unset($map[$id]);
        }
    }
    foreach ($map as $leftover) {
        $leftover['order'] = $orderNum++;
        $ordered[] = $leftover;
    }

    if (!save_json_atomic($portfolioPath, $ordered)) {
        json_out(array('error' => 'data/portfolio.json 저장에 실패했습니다.'), 500);
    }
    json_out($ordered);
}

// 11. 이미지 업로드
if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (empty($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
        json_out(array('error' => '업로드할 파일이 없습니다.'), 400);
    }

    $file = $_FILES['file'];
    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        json_out(array('error' => '파일 업로드 중 오류가 발생했습니다. (코드: ' . (int)$file['error'] . ')'), 400);
    }
    if ((int)$file['size'] > $maxUploadBytes) {
        json_out(array('error' => '이미지 용량이 제한을 초과했습니다.'), 400);
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        json_out(array('error' => '허용되지 않는 이미지 형식입니다. (jpg, jpeg, png, webp)'), 400);
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    if ($imgInfo === false) {
        json_out(array('error' => '유효한 이미지 파일이 아닙니다.'), 400);
    }

    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $saveExt = ($ext === 'jpeg') ? 'jpg' : $ext;
    $filename = 'upload_' . date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $saveExt;
    $destPath = $uploadDir . '/' . $filename;

    if (!resize_and_save_image($file['tmp_name'], $destPath, $saveExt, $maxImageWidth, $imageQuality)) {
        json_out(array('error' => '이미지 저장에 실패했습니다. assets/images 폴더의 쓰기 권한을 확인하세요.'), 500);
    }

    @chmod($destPath, 0644);
    json_out(array('path' => 'assets/images/' . $filename));
}

// 12. 동영상 업로드 (최대 30MB)
if ($action === 'upload_video' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (empty($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
        json_out(array('error' => '업로드할 동영상 파일이 없습니다. (서버 post_max_size 제한 초과 가능)'), 400);
    }

    $file = $_FILES['file'];
    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        if ((int)$file['error'] === UPLOAD_ERR_INI_SIZE || (int)$file['error'] === UPLOAD_ERR_FORM_SIZE) {
            json_out(array('error' => '서버의 최대 업로드 용량 제한을 초과했습니다. (최대 30MB 이하)'), 400);
        }
        json_out(array('error' => '동영상 업로드 중 오류가 발생했습니다. (코드: ' . (int)$file['error'] . ')'), 400);
    }
    if ((int)$file['size'] <= 0) {
        json_out(array('error' => '빈 파일은 업로드할 수 없습니다.'), 400);
    }
    if ((int)$file['size'] > $maxVideoBytes) {
        json_out(array('error' => '동영상 용량은 최대 30MB 이하만 업로드할 수 있습니다.'), 400);
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedVideoExt, true)) {
        json_out(array('error' => '허용되지 않는 동영상 형식입니다. (mp4, webm, mov만 가능)'), 400);
    }

    if (!is_dir($videoUploadDir)) {
        @mkdir($videoUploadDir, 0755, true);
    }

    $stem = preg_replace('/[^a-zA-Z0-9_-]+/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
    $stem = trim($stem, '_');
    if ($stem === '') $stem = 'video';
    $filename = $stem . '_' . date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
    $destPath = $videoUploadDir . '/' . $filename;

    if (!@move_uploaded_file($file['tmp_name'], $destPath)) {
        json_out(array('error' => '동영상 저장에 실패했습니다. assets/videos 폴더의 쓰기 권한을 확인하세요.'), 500);
    }

    @chmod($destPath, 0644);
    $sizeMB = round(((int)$file['size']) / (1024 * 1024), 2);
    json_out(array('path' => 'assets/videos/' . $filename, 'filename' => $filename, 'sizeMB' => $sizeMB));
}

// 13. Videos CRUD
if ($action === 'videos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $items = load_json_file($videosPath, array());
    if (!is_array($items)) $items = array();
    usort($items, function ($a, $b) {
        $oa = isset($a['order']) ? (int)$a['order'] : 9999;
        $ob = isset($b['order']) ? (int)$b['order'] : 9999;
        return $oa - $ob;
    });
    json_out(array_values($items));
}

if ($action === 'video_create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    $items = load_json_file($videosPath, array());
    if (!is_array($items)) $items = array();
    $title = isset($body['title']) ? trim((string)$body['title']) : '';
    if ($title === '') json_out(array('error' => '영상 제목을 입력해 주세요.'), 400);
    $maxOrder = 0;
    foreach ($items as $it) {
        $o = isset($it['order']) ? (int)$it['order'] : 0;
        if ($o > $maxOrder) $maxOrder = $o;
    }
    $newItem = array(
        'id' => slugify_id($title),
        'order' => $maxOrder + 1,
        'title' => $title,
        'category' => isset($body['category']) ? trim((string)$body['category']) : '',
        'year' => isset($body['year']) ? trim((string)$body['year']) : date('Y'),
        'videoUrl' => isset($body['videoUrl']) ? trim((string)$body['videoUrl']) : '',
        'thumbnail' => isset($body['thumbnail']) ? trim((string)$body['thumbnail']) : '',
        'desc' => isset($body['desc']) ? trim((string)$body['desc']) : '',
    );
    $items[] = $newItem;
    if (!save_json_atomic($videosPath, array_values($items))) {
        json_out(array('error' => 'data/videos.json 저장에 실패했습니다.'), 500);
    }
    json_out($newItem, 201);
}

if ($action === 'video_update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    $id = isset($body['id']) ? trim((string)$body['id']) : '';
    $items = load_json_file($videosPath, array());
    if (!is_array($items)) $items = array();
    $found = false;
    foreach ($items as &$it) {
        if (isset($it['id']) && $it['id'] === $id) {
            $it['title'] = isset($body['title']) ? trim((string)$body['title']) : $it['title'];
            $it['category'] = isset($body['category']) ? trim((string)$body['category']) : '';
            $it['year'] = isset($body['year']) ? trim((string)$body['year']) : '';
            $it['videoUrl'] = isset($body['videoUrl']) ? trim((string)$body['videoUrl']) : '';
            $it['thumbnail'] = isset($body['thumbnail']) ? trim((string)$body['thumbnail']) : '';
            $it['desc'] = isset($body['desc']) ? trim((string)$body['desc']) : '';
            $found = $it;
            break;
        }
    }
    unset($it);
    if (!$found) json_out(array('error' => '해당 영상을 찾을 수 없습니다.'), 404);
    if (!save_json_atomic($videosPath, array_values($items))) {
        json_out(array('error' => 'data/videos.json 저장에 실패했습니다.'), 500);
    }
    json_out($found);
}

if ($action === 'video_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    $id = isset($body['id']) ? trim((string)$body['id']) : '';
    $items = load_json_file($videosPath, array());
    if (!is_array($items)) $items = array();
    $newItems = array();
    $deleted = false;
    foreach ($items as $it) {
        if (isset($it['id']) && $it['id'] === $id) { $deleted = true; continue; }
        $newItems[] = $it;
    }
    if (!$deleted) json_out(array('error' => '삭제할 영상을 찾을 수 없습니다.'), 404);
    foreach ($newItems as $idx => &$it) { $it['order'] = $idx + 1; }
    unset($it);
    if (!save_json_atomic($videosPath, $newItems)) {
        json_out(array('error' => 'data/videos.json 저장에 실패했습니다.'), 500);
    }
    json_out(array('ok' => true));
}

if ($action === 'video_reorder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body = read_json_body();
    $ids = isset($body['ids']) && is_array($body['ids']) ? $body['ids'] : array();
    $items = load_json_file($videosPath, array());
    if (!is_array($items)) $items = array();
    $map = array();
    foreach ($items as $it) { if (isset($it['id'])) $map[$it['id']] = $it; }
    $ordered = array();
    $orderNum = 1;
    foreach ($ids as $id) {
        if (isset($map[$id])) {
            $map[$id]['order'] = $orderNum++;
            $ordered[] = $map[$id];
            unset($map[$id]);
        }
    }
    foreach ($map as $leftover) {
        $leftover['order'] = $orderNum++;
        $ordered[] = $leftover;
    }
    if (!save_json_atomic($videosPath, $ordered)) {
        json_out(array('error' => 'data/videos.json 저장에 실패했습니다.'), 500);
    }
    json_out($ordered);
}

json_out(array('error' => '지원하지 않는 요청입니다.'), 404);
