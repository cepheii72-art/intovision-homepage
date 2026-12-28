<?php
/**
 * 인트로비전(INTROVISION) — 홈페이지 문의 폼 전용 메일 발송기
 * - PHP 5.2 ~ 8.4 전 버전 호환 문법 사용 (구버전 Cafe24 등 호스팅 대응)
 * - 서버의 PHPMailer v5 / v6 경로를 자동 탐지하여 다중 첨부파일(한글 파일명 포함) 전송
 */

@date_default_timezone_set('Asia/Seoul');

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

function send_http_status($statusCode)
{
    $code = (int)$statusCode;
    $reasons = array(
        200 => 'OK',
        400 => 'Bad Request',
        403 => 'Forbidden',
        405 => 'Method Not Allowed',
        413 => 'Payload Too Large',
        500 => 'Internal Server Error',
    );
    $reason = isset($reasons[$code]) ? $reasons[$code] : 'OK';
    header('HTTP/1.1 ' . $code . ' ' . $reason, true, $code);
}

function respond_json($statusCode, $success, $message)
{
    send_http_status($statusCode);
    $payload = array(
        'success' => (bool)$success,
        'message' => (string)$message,
    );
    if (defined('JSON_UNESCAPED_UNICODE')) {
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode($payload);
    }
    exit;
}

function clean_single_line($value, $maxLen)
{
    $text = trim(str_replace(array("\r", "\n", "\0"), ' ', (string)$value));
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $maxLen, 'UTF-8');
    }
    return substr($text, 0, $maxLen);
}

/**
 * 리눅스 C 로케일에서 basename()이 앞쪽 한글을 잘라먹는 문제를 피하기 위해
 * 정규식으로 경로를 제거하고 안전한 원본 파일명만 추출한다.
 */
function safe_original_filename($rawName)
{
    $name = preg_replace('/^.*[\\\\\\/]/', '', (string)$rawName);
    $name = preg_replace('/[\x00-\x1F\x7F]+/', '', (string)$name);
    $name = trim((string)$name);
    return $name !== '' ? $name : 'attachment';
}

function format_file_bytes($bytes)
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / 1048576, 2) . ' MB';
}

function esc_html($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function try_load_phpmailer_v6($baseDir, &$checkedPaths)
{
    if (version_compare(PHP_VERSION, '5.5.0', '<')) {
        return null;
    }

    $v6Candidates = array(
        $baseDir . '/PHPMailer/src/PHPMailer.php',
        $baseDir . '/PHPMailer/PHPMailer.php',
    );
    $subDirs = @glob($baseDir . '/PHPMailer/*', GLOB_ONLYDIR);
    if (is_array($subDirs)) {
        foreach ($subDirs as $subDir) {
            $v6Candidates[] = $subDir . '/src/PHPMailer.php';
            $v6Candidates[] = $subDir . '/PHPMailer.php';
        }
    }

    $v6Class = 'PHPMailer\\PHPMailer\\PHPMailer';
    foreach ($v6Candidates as $mailFile) {
        $checkedPaths[] = $mailFile;
        if (is_file($mailFile)) {
            $dir = dirname($mailFile);
            $excFile = $dir . '/Exception.php';
            $smtpFile = $dir . '/SMTP.php';
            if (is_file($excFile)) {
                require_once $excFile;
            }
            require_once $mailFile;
            if (is_file($smtpFile)) {
                require_once $smtpFile;
            }
            if (class_exists($v6Class)) {
                return new $v6Class(true);
            }
        }
    }
    return null;
}

function try_load_phpmailer_v5($baseDir, &$checkedPaths)
{
    $v5Candidates = array(
        $baseDir . '/PHPMailer/class.phpmailer.php',
        $baseDir . '/PHPMailer/PHPMailerAutoload.php',
        $baseDir . '/class.phpmailer.php',
    );
    $subDirs = @glob($baseDir . '/PHPMailer/*', GLOB_ONLYDIR);
    if (is_array($subDirs)) {
        foreach ($subDirs as $subDir) {
            $v5Candidates[] = $subDir . '/class.phpmailer.php';
            $v5Candidates[] = $subDir . '/PHPMailerAutoload.php';
        }
    }
    if (function_exists('stream_resolve_include_path')) {
        $resolvedInclude = @stream_resolve_include_path('class.phpmailer.php');
        if ($resolvedInclude !== false) {
            $v5Candidates[] = $resolvedInclude;
        }
    }

    foreach ($v5Candidates as $loaderFile) {
        $checkedPaths[] = $loaderFile;
        if (is_file($loaderFile)) {
            $dir = dirname($loaderFile);
            if (basename($loaderFile) === 'PHPMailerAutoload.php') {
                require_once $loaderFile;
            } else {
                require_once $loaderFile;
                $smtpFile = $dir . '/class.smtp.php';
                if (is_file($smtpFile)) {
                    require_once $smtpFile;
                }
            }
            if (class_exists('PHPMailer')) {
                return new PHPMailer(true);
            }
        }
    }
    return null;
}

function create_phpmailer_instance()
{
    $baseDir = dirname(__FILE__);
    $checkedPaths = array();

    if (version_compare(PHP_VERSION, '5.5.0', '<')) {
        $mail = try_load_phpmailer_v5($baseDir, $checkedPaths);
        if ($mail !== null) {
            return $mail;
        }
        $mail = try_load_phpmailer_v6($baseDir, $checkedPaths);
        if ($mail !== null) {
            return $mail;
        }
    } else {
        $mail = try_load_phpmailer_v6($baseDir, $checkedPaths);
        if ($mail !== null) {
            return $mail;
        }
        $mail = try_load_phpmailer_v5($baseDir, $checkedPaths);
        if ($mail !== null) {
            return $mail;
        }
    }

    $hint = !empty($checkedPaths) ? basename(dirname($checkedPaths[0])) : 'PHPMailer';
    throw new Exception('서버에서 PHPMailer 라이브러리를 찾을 수 없습니다. (PHP ' . PHP_VERSION . ', 기준 폴더: ' . $hint . ')');
}

function collect_uploaded_files()
{
    $collected = array();
    if (empty($_FILES) || !is_array($_FILES)) {
        return $collected;
    }

    foreach ($_FILES as $fileEntry) {
        if (!isset($fileEntry['name'])) {
            continue;
        }
        if (is_array($fileEntry['name'])) {
            $count = count($fileEntry['name']);
            for ($i = 0; $i < $count; $i++) {
                $err = isset($fileEntry['error'][$i]) ? (int)$fileEntry['error'][$i] : UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $collected[] = array(
                    'name' => isset($fileEntry['name'][$i]) ? (string)$fileEntry['name'][$i] : '',
                    'tmp_name' => isset($fileEntry['tmp_name'][$i]) ? (string)$fileEntry['tmp_name'][$i] : '',
                    'error' => $err,
                    'size' => isset($fileEntry['size'][$i]) ? (int)$fileEntry['size'][$i] : 0,
                );
            }
        } else {
            $err = isset($fileEntry['error']) ? (int)$fileEntry['error'] : UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $collected[] = array(
                'name' => (string)$fileEntry['name'],
                'tmp_name' => isset($fileEntry['tmp_name']) ? (string)$fileEntry['tmp_name'] : '',
                'error' => $err,
                'size' => isset($fileEntry['size']) ? (int)$fileEntry['size'] : 0,
            );
        }
    }

    return $collected;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond_json(405, false, '허용되지 않은 요청 방식입니다.');
}

// PHP post_max_size 초과 시 $_POST와 $_FILES가 모두 비어 전달됨
$contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
if ($contentLength > 0 && empty($_POST) && empty($_FILES)) {
    $serverLimit = ini_get('post_max_size');
    $limitMsg = $serverLimit ? ' (서버 제한: ' . $serverLimit . ')' : '';
    respond_json(
        413,
        false,
        '첨부 파일 총 용량이 서버 전송 한도를 초과했습니다' . $limitMsg . '. 용량을 줄이거나 이메일로 직접 보내주세요.'
    );
}

$configFile = dirname(__FILE__) . '/contact_mail_config.php';
if (!is_file($configFile)) {
    respond_json(500, false, '메일 설정 파일(contact_mail_config.php)이 누락되었습니다.');
}
$cfg = require $configFile;
if (!is_array($cfg)) {
    respond_json(500, false, '메일 설정 형식이 올바르지 않습니다.');
}

// 스팸 봇 허니팟 검사
$honey = isset($_POST['_honey']) ? trim((string)$_POST['_honey']) : '';
if ($honey !== '') {
    respond_json(200, true, '의뢰서가 정상적으로 접수되었습니다.');
}

// 입력값 추출 및 검증 (인트로비전 프로젝트 의뢰 폼 필드)
$name = clean_single_line(isset($_POST['name']) ? $_POST['name'] : '', 100);
$organization = clean_single_line(isset($_POST['organization']) ? $_POST['organization'] : '', 120);
$email = clean_single_line(isset($_POST['email']) ? $_POST['email'] : '', 160);
$phone = clean_single_line(isset($_POST['phone']) ? $_POST['phone'] : '', 60);
$projectType = clean_single_line(isset($_POST['projectType']) ? $_POST['projectType'] : '', 120);
$budget = clean_single_line(isset($_POST['budget']) ? $_POST['budget'] : '협의 후 결정', 100);
$schedule = clean_single_line(isset($_POST['schedule']) ? $_POST['schedule'] : '', 120);
$referenceProject = clean_single_line(isset($_POST['referenceProject']) ? $_POST['referenceProject'] : '', 160);
$rawMessage = isset($_POST['message']) ? trim((string)$_POST['message']) : '';
$message = function_exists('mb_substr')
    ? mb_substr($rawMessage, 0, 10000, 'UTF-8')
    : substr($rawMessage, 0, 10000);

if ($name === '' || $email === '' || $projectType === '' || $message === '') {
    respond_json(400, false, '담당자명, 이메일, 프로젝트 분야, 상세 내용을 모두 입력해 주세요.');
}

$isValidEmail = function_exists('filter_var')
    ? (filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
    : (preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email) === 1);
if (!$isValidEmail) {
    respond_json(400, false, '올바른 이메일 주소를 입력해 주세요.');
}

// 첨부파일 검증 및 목록 정리
$rawFiles = collect_uploaded_files();
$maxTotalBytes = isset($cfg['max_total_bytes']) ? (int)$cfg['max_total_bytes'] : 10485760;
$allowedExt = isset($cfg['allowed_extensions']) && is_array($cfg['allowed_extensions'])
    ? $cfg['allowed_extensions']
    : array();

$validatedFiles = array();
$totalBytes = 0;

foreach ($rawFiles as $file) {
    $safeName = safe_original_filename($file['name']);
    $errCode = $file['error'];

    if ($errCode !== UPLOAD_ERR_OK) {
        if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
            respond_json(
                413,
                false,
                '파일 "' . $safeName . '"의 용량이 서버 업로드 제한을 초과했습니다. 더 작은 파일로 시도하거나 직접 메일로 보내주세요.'
            );
        }
        respond_json(400, false, '파일 "' . $safeName . '" 업로드 중 오류가 발생했습니다. (코드: ' . $errCode . ')');
    }

    $tmpPath = $file['tmp_name'];
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        respond_json(400, false, '업로드된 파일 "' . $safeName . '"의 임시 경로를 확인할 수 없습니다.');
    }

    $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
    if (!empty($allowedExt) && ($ext === '' || !in_array($ext, $allowedExt, true))) {
        respond_json(400, false, '허용되지 않은 파일 형식입니다: ' . $safeName);
    }

    $fileSize = (int)filesize($tmpPath);
    $totalBytes += $fileSize;
    if ($totalBytes > $maxTotalBytes) {
        respond_json(413, false, '첨부 파일 합계 용량이 10MB를 초과했습니다. 파일을 줄이거나 이메일로 직접 보내주세요.');
    }

    $validatedFiles[] = array(
        'tmp_name' => $tmpPath,
        'name' => $safeName,
        'size' => $fileSize,
    );
}

try {
    $mail = create_phpmailer_instance();
    $mail->IsSMTP();
    $mail->Host = $cfg['smtp_host'];
    $mail->SMTPAuth = true;
    $mail->Username = $cfg['smtp_username'];
    $mail->Password = $cfg['smtp_password'];
    $mail->SMTPSecure = $cfg['smtp_secure'];
    $mail->Port = (int)$cfg['smtp_port'];
    $mail->CharSet = 'UTF-8';
    $mail->Encoding = 'base64';

    $mail->SetFrom($cfg['from_email'], $cfg['from_name']);
    $mail->AddAddress($cfg['to_email'], isset($cfg['to_name']) ? $cfg['to_name'] : '');
    $mail->AddReplyTo($email, $name);

    $senderLabel = $organization !== '' ? $organization : $name;
    $mail->Subject = '[인트로비전 프로젝트 의뢰] ' . $projectType . ' - ' . $senderLabel;

    $attachHtmlRows = '없음';
    $attachTextRows = '없음';
    if (!empty($validatedFiles)) {
        $htmlItems = array();
        $textItems = array();
        foreach ($validatedFiles as $vf) {
            $mail->AddAttachment($vf['tmp_name'], $vf['name']);
            $label = $vf['name'] . ' (' . format_file_bytes($vf['size']) . ')';
            $htmlItems[] = '<li>' . esc_html($label) . '</li>';
            $textItems[] = '- ' . $label;
        }
        $attachHtmlRows = '<ul style="margin:0;padding-left:18px;">' . implode('', $htmlItems) . '</ul>';
        $attachTextRows = implode("\n", $textItems);
    }

    $displayOrg = $organization !== '' ? $organization : '-';
    $displayPhone = $phone !== '' ? $phone : '-';
    $displayBudget = $budget !== '' ? $budget : '협의 후 결정';
    $displaySchedule = $schedule !== '' ? $schedule : '-';
    $displayRef = $referenceProject !== '' ? $referenceProject : '-';
    $receivedAt = date('Y-m-d H:i:s');

    $htmlBody =
        '<div style="font-family:\'Malgun Gothic\',AppleSDGothicNeo,sans-serif;color:#111111;max-width:680px;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;color:#b80000;">인트로비전 프로젝트 수주 · 견적 의뢰</h2>'
        . '<table style="width:100%;border-collapse:collapse;border:1px solid #e5e5e0;font-size:14px;">'
        . '<tr><th style="width:140px;padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">성함 / 담당자명</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;">' . esc_html($name) . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">회사 / 기관명</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;">' . esc_html($displayOrg) . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">이메일</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;"><a href="mailto:' . esc_html($email) . '">' . esc_html($email) . '</a></td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">연락처</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;">' . esc_html($displayPhone) . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">프로젝트 분야</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;">' . esc_html($projectType) . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">예상 예산</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;">' . esc_html($displayBudget) . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">희망 일정 / 납기</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;">' . esc_html($displaySchedule) . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">참고 포트폴리오</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;">' . esc_html($displayRef) . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;vertical-align:top;">상세 내용</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;line-height:1.6;">' . nl2br(esc_html($message)) . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;vertical-align:top;">첨부 파일</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;">' . $attachHtmlRows . '</td></tr>'
        . '<tr><th style="padding:10px 12px;background:#f7f7f5;border:1px solid #e5e5e0;text-align:left;">접수 시각</th>'
        . '<td style="padding:10px 12px;border:1px solid #e5e5e0;color:#737373;">' . esc_html($receivedAt) . '</td></tr>'
        . '</table>'
        . '</div>';

    $mail->IsHTML(true);
    $mail->Body = $htmlBody;
    $mail->AltBody =
        "[인트로비전 프로젝트 의뢰서]\n"
        . "담당자명: {$name}\n"
        . "회사/기관명: {$displayOrg}\n"
        . "이메일: {$email}\n"
        . "연락처: {$displayPhone}\n"
        . "프로젝트 분야: {$projectType}\n"
        . "예상 예산: {$displayBudget}\n"
        . "희망 일정: {$displaySchedule}\n"
        . "참고 포트폴리오: {$displayRef}\n\n"
        . "[프로젝트 상세 내용]\n{$message}\n\n"
        . "[첨부 파일]\n{$attachTextRows}\n\n"
        . "접수 시각: {$receivedAt}\n";

    if (!$mail->Send()) {
        throw new Exception($mail->ErrorInfo ? $mail->ErrorInfo : '메일 발송에 실패했습니다.');
    }

    respond_json(200, true, '의뢰서가 정상적으로 전송되었습니다. 확인 후 빠르게 회신드리겠습니다.');
} catch (Exception $e) {
    respond_json(
        500,
        false,
        '메일 발송 중 오류가 발생했습니다. (' . $e->getMessage() . ')'
    );
}
