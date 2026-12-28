<?php
/**
 * 인트로비전 PHP 관리자 외부 설정 예시 파일 (Cafe24 등 웹호스팅용)
 * - 이 파일을 admin/auth_config.php 로 복사한 뒤 비밀번호를 반드시 변경해 사용하세요.
 * - 브라우저 직접 접근 시 403 차단
 */
if (basename(__FILE__) === basename(isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : '')) {
    header('HTTP/1.1 403 Forbidden', true, 403);
    exit('Forbidden');
}

return array(
    // 관리자 로그인 비밀번호 (실제 운영 시 password_hash('내비밀번호', PASSWORD_DEFAULT) 결과 권장)
    // 평문을 넣어도 동작하지만, 보안을 위해 password_hash() 해시 사용을 강력히 권장합니다.
    'admin_password' => 'CHANGE_THIS_PASSWORD',

    // 세션 유지 시간(초) — 기본 4시간
    'session_lifetime' => 14400,

    // 이미지 업로드 최대 용량 (MB)
    'max_upload_mb' => 10,

    // 자동 리사이즈 최대 가로폭 (px, GD 확장 사용 시)
    'max_image_width' => 1600,

    // JPEG 저장 품질 (1~100)
    'image_quality' => 85,

    // 허용 이미지 확장자
    'allowed_extensions' => array('jpg', 'jpeg', 'png', 'webp'),

    // 동영상 업로드 최대 용량 (MB)
    'max_video_upload_mb' => 30,

    // 허용 동영상 확장자
    'allowed_video_extensions' => array('mp4', 'webm', 'mov'),
);
