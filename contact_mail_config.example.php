<?php
/**
 * 인트로비전 홈페이지 문의 폼 전용 SMTP 외부 설정 예시 파일
 * - 이 파일을 contact_mail_config.php로 복사한 뒤 실제 SMTP 계정·앱 비밀번호를 입력해 사용하세요.
 * - 브라우저에서 직접 접근 시 403 차단
 * - PHP 5.2 ~ 8.4 호환 문법(array) 사용
 */
if (basename(__FILE__) === basename(isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : '')) {
    header('HTTP/1.1 403 Forbidden', true, 403);
    exit('Forbidden');
}

return array(
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 465,
    'smtp_secure' => 'ssl',
    'smtp_username' => 'YOUR_SMTP_EMAIL@gmail.com',
    'smtp_password' => 'YOUR_SMTP_APP_PASSWORD',
    'from_email' => 'YOUR_SMTP_EMAIL@gmail.com',
    'from_name' => '인트로비전 홈페이지 문의',
    'to_email' => 'procam@naver.com',
    'to_name' => '인트로비전',
    'max_total_bytes' => 10485760,
    'allowed_extensions' => array(
        'pdf', 'ppt', 'pptx', 'hwp', 'hwpx',
        'doc', 'docx', 'xls', 'xlsx',
        'zip', '7z',
        'jpg', 'jpeg', 'png', 'webp', 'gif',
        'txt', 'csv',
    ),
);
