<?php
/**
 * 인트로비전(INTROVISION) Cafe24용 PHP 관리자 웹 대시보드
 * - 접속 주소: https://도메인/admin/
 * - 실제 비밀번호는 admin/auth_config.php 에서 설정합니다.
 */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
?><!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <title>INTROVISION 관리자</title>
  <link rel="icon" type="image/png" href="../assets/images/logo-symbol.png">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/projectnoonnu/noonfonts_three@1.0/D2Coding.css">
  <style>
    :root {
      --bg: #f5f5f2;
      --surface: #ffffff;
      --ink: #111111;
      --muted: #666666;
      --line: #e2e2dc;
      --red: #b80000;
      --red-dark: #930000;
      --mono: "D2Coding", ui-monospace, monospace;
      --sans: "Pretendard Variable", "Pretendard", -apple-system, sans-serif;
    }
    * { box-sizing: border-box; }
    [hidden] { display: none !important; }
    body {
      margin: 0;
      font-family: var(--sans);
      background: var(--bg);
      color: var(--ink);
      line-height: 1.5;
    }

    /* 로그인 화면 */
    .login-screen {
      min-height: 100vh;
      display: grid;
      place-items: center;
      padding: 1.5rem;
    }
    .login-card {
      width: min(100%, 380px);
      background: var(--surface);
      border: 1px solid var(--line);
      padding: 2rem 1.75rem;
    }
    .login-brand {
      display: flex;
      align-items: center;
      gap: 0.65rem;
      margin-bottom: 1.25rem;
      font-weight: 700;
      letter-spacing: 0.04em;
    }
    .login-brand img {
      height: 36px;
      width: auto;
      display: block;
    }
    .login-note {
      margin: 0.75rem 0 0;
      font-size: 0.8rem;
      color: var(--red);
    }

    /* 상단 바 */
    .topbar {
      position: sticky;
      top: 0;
      z-index: 20;
      background: var(--ink);
      color: #fff;
      padding: 0.9rem 1.5rem;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 1rem;
      flex-wrap: wrap;
    }
    .brand {
      display: flex;
      align-items: center;
      gap: 0.65rem;
      font-weight: 700;
      letter-spacing: 0.04em;
    }
    .brand-logo {
      height: 36px;
      width: auto;
      object-fit: contain;
      display: block;
      filter: brightness(0) invert(1);
      flex-shrink: 0;
    }
    .top-actions {
      display: flex;
      align-items: center;
      gap: 0.6rem;
      flex-wrap: wrap;
    }
    .tabs {
      display: flex;
      gap: 0.25rem;
      background: #232323;
      padding: 0.2rem;
    }
    .tab-btn {
      border: 0;
      background: transparent;
      color: #cfcfcf;
      padding: 0.45rem 0.95rem;
      font-size: 0.88rem;
      font-weight: 600;
      cursor: pointer;
    }
    .tab-btn[aria-selected="true"] {
      background: var(--red);
      color: #fff;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.4rem;
      padding: 0.55rem 1rem;
      font-size: 0.86rem;
      font-weight: 600;
      border: 1px solid var(--ink);
      background: var(--surface);
      color: var(--ink);
      cursor: pointer;
      text-decoration: none;
    }
    .btn-primary {
      background: var(--red);
      border-color: var(--red);
      color: #fff;
    }
    .btn-primary:hover { background: var(--red-dark); }
    .btn-sm { padding: 0.32rem 0.6rem; font-size: 0.78rem; }
    .btn-danger { color: var(--red); border-color: #d7a5a5; }
    .btn-danger:hover { background: var(--red); color: #fff; border-color: var(--red); }

    .wrap {
      max-width: 1280px;
      margin: 0 auto;
      padding: 1.5rem;
    }
    .grid-2 {
      display: grid;
      grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
      gap: 1.5rem;
      align-items: start;
    }
    .panel {
      background: var(--surface);
      border: 1px solid var(--line);
      padding: 1.25rem;
    }
    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding-bottom: 0.85rem;
      margin-bottom: 1rem;
      border-bottom: 1px solid var(--line);
    }
    .panel-head h2 { margin: 0; font-size: 1.08rem; }
    .mono { font-family: var(--mono); font-size: 0.78rem; color: var(--muted); }

    .item-list { display: grid; gap: 0.65rem; }
    .item-card {
      display: grid;
      grid-template-columns: 92px minmax(0, 1fr) auto;
      gap: 0.85rem;
      align-items: center;
      padding: 0.65rem;
      border: 1px solid var(--line);
      background: #fafaf8;
    }
    .item-card.active {
      border-color: var(--red);
      background: #fff8f8;
    }
    .item-thumb {
      width: 92px;
      height: 58px;
      object-fit: cover;
      background: #222;
      border: 1px solid var(--line);
    }
    .item-info h3 { margin: 0; font-size: 0.94rem; line-height: 1.3; }
    .item-info p { margin: 0.2rem 0 0; font-size: 0.78rem; color: var(--muted); }
    .item-actions {
      display: flex;
      gap: 0.3rem;
      flex-wrap: wrap;
      justify-content: flex-end;
    }

    .field {
      margin-bottom: 0.85rem;
      display: flex;
      flex-direction: column;
      gap: 0.3rem;
    }
    .row-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 0.75rem;
    }
    label { font-size: 0.82rem; font-weight: 600; }
    input[type="text"],
    input[type="url"],
    input[type="email"],
    input[type="password"],
    select,
    textarea {
      width: 100%;
      padding: 0.58rem 0.7rem;
      font: inherit;
      font-size: 0.9rem;
      border: 1px solid #cfcfc8;
      background: #fff;
    }
    textarea { resize: vertical; }
    .upload-box {
      display: flex;
      gap: 0.65rem;
      align-items: center;
      flex-wrap: wrap;
    }
    .preview-img {
      margin-top: 0.4rem;
      width: 100%;
      max-height: 180px;
      object-fit: cover;
      border: 1px solid var(--line);
      background: #111;
    }
    .preview-video {
      margin-top: 0.4rem;
      width: 100%;
      max-height: 220px;
      display: block;
      border: 1px solid var(--line);
      background: #000;
    }
    .preview-video-embed {
      margin-top: 0.4rem;
      position: relative;
      width: 100%;
      aspect-ratio: 16 / 9;
      background: #000;
      border: 1px solid var(--line);
    }
    .preview-video-embed iframe {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      border: 0;
    }
    .gallery-list {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
      gap: 0.5rem;
      margin-top: 0.4rem;
    }
    .gallery-chip {
      position: relative;
      border: 1px solid var(--line);
      background: #111;
    }
    .gallery-chip img {
      width: 100%;
      height: 68px;
      object-fit: cover;
      display: block;
    }
    .gallery-chip button {
      position: absolute;
      top: 2px;
      right: 2px;
      border: 0;
      background: rgba(17, 17, 17, 0.85);
      color: #fff;
      font-size: 0.72rem;
      padding: 0.1rem 0.35rem;
      cursor: pointer;
    }
    .checkbox-row {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      font-size: 0.88rem;
      font-weight: 600;
    }
    .form-footer {
      margin-top: 1rem;
      padding-top: 0.9rem;
      border-top: 1px solid var(--line);
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
    }
    .toast {
      position: fixed;
      bottom: 1.25rem;
      left: 50%;
      transform: translateX(-50%);
      padding: 0.7rem 1.25rem;
      background: var(--ink);
      color: #fff;
      font-size: 0.86rem;
      z-index: 100;
    }
    dialog {
      border: 1px solid var(--line);
      padding: 1.5rem;
      width: min(92vw, 420px);
    }
    dialog::backdrop {
      background: rgba(0, 0, 0, 0.6);
      overflow: hidden;
      overscroll-behavior: contain;
    }
    dialog:modal { overscroll-behavior: contain; }
    .dialog-actions {
      display: flex;
      justify-content: flex-end;
      gap: 0.5rem;
      margin-top: 1.25rem;
    }
    @media (max-width: 960px) {
      .grid-2 { grid-template-columns: 1fr; }
      .item-card { grid-template-columns: 72px minmax(0, 1fr); }
      .item-actions { grid-column: 1 / -1; justify-content: flex-start; }
    }
    @media (max-width: 720px) {
      .topbar { padding: 0.85rem 1rem; }
      .top-actions { width: 100%; flex-direction: column; align-items: stretch; }
      .tabs { display: grid; grid-template-columns: repeat(2, 1fr); }
      .tab-btn { min-height: 44px; padding: 0.5rem; }
      .wrap { padding: 1rem; padding-bottom: max(1.5rem, env(safe-area-inset-bottom)); }
      .row-2 { grid-template-columns: 1fr; }
      input[type="text"],
      input[type="url"],
      input[type="email"],
      input[type="password"],
      select,
      textarea {
        font-size: 16px;
        min-height: 44px;
      }
      .btn { min-height: 44px; }
      .item-actions .btn-sm { min-height: 38px; padding: 0.35rem 0.7rem; }
    }
  </style>
</head>
<body>
  <!-- 로그인 화면 -->
  <section id="login-screen" class="login-screen">
    <div class="login-card">
      <div class="login-brand">
        <img src="../assets/images/logo-symbol.png" alt="" aria-hidden="true">
        <span>INTROVISION 관리자</span>
      </div>
      <form id="login-form">
        <div class="field">
          <label for="login-password">관리자 비밀번호</label>
          <input type="password" id="login-password" autocomplete="current-password" required placeholder="비밀번호 입력">
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">로그인</button>
        <p class="login-note" id="login-msg" hidden></p>
      </form>
      <p style="margin:1.25rem 0 0; font-size:0.78rem; color:#666;">
        비밀번호는 서버의 <span class="mono">admin/auth_config.php</span>에서 변경할 수 있습니다.
      </p>
    </div>
  </section>

  <!-- 관리자 앱 -->
  <div id="admin-app" hidden>
    <header class="topbar">
      <div class="brand">
        <img class="brand-logo" src="../assets/images/logo-symbol.png" alt="" aria-hidden="true">
        <span>INTROVISION 관리자</span>
      </div>

      <div class="top-actions">
        <div class="tabs" role="tablist">
          <button type="button" class="tab-btn" role="tab" data-tab="portfolio" aria-selected="true">포트폴리오 관리</button>
          <button type="button" class="tab-btn" role="tab" data-tab="videos" aria-selected="false">Videos 관리</button>
          <button type="button" class="tab-btn" role="tab" data-tab="settings" aria-selected="false">사이트 · 문의 설정</button>
        </div>
        <a class="btn btn-sm" href="../" target="_blank" rel="noopener">홈페이지 보기 ↗</a>
        <button type="button" class="btn btn-sm" id="btn-logout">로그아웃</button>
      </div>
    </header>

    <main class="wrap">
      <!-- 탭 1: 포트폴리오 관리 -->
      <section id="tab-portfolio" class="grid-2">
        <div class="panel">
          <div class="panel-head">
            <h2>등록된 포트폴리오 (<span id="count-badge">0</span>)</h2>
            <button type="button" class="btn btn-primary btn-sm" id="btn-new">+ 새 프로젝트</button>
          </div>
          <div class="item-list" id="portfolio-list"></div>
        </div>

        <div class="panel">
          <div class="panel-head">
            <h2 id="form-mode-title">새 프로젝트 추가</h2>
            <span class="mono" id="editing-id-label">NEW</span>
          </div>

          <form id="portfolio-form">
            <input type="hidden" id="f-id">

            <div class="field">
              <label for="f-title">프로젝트 제목 *</label>
              <input type="text" id="f-title" required placeholder="예: 시화호조력문화관 써클 360° 영상물">
            </div>

            <div class="field">
              <label for="f-subtitle">부제 / 한 줄 설명</label>
              <input type="text" id="f-subtitle" placeholder="예: 복합문화공간 360도 프로젝션 미디어">
            </div>

            <div class="row-2">
              <div class="field">
                <label for="f-category">카테고리</label>
                <select id="f-category"></select>
              </div>
              <div class="field">
                <label for="f-year">연도</label>
                <input type="text" id="f-year" placeholder="2026">
              </div>
            </div>

            <div class="field">
              <label for="f-client">클라이언트 / 기관명</label>
              <input type="text" id="f-client" placeholder="예: K-water 시화호조력문화관">
            </div>

            <div class="field">
              <label for="f-thumbnail">대표 이미지 (경로 또는 업로드)</label>
              <div class="upload-box">
                <input type="text" id="f-thumbnail" placeholder="assets/images/..." style="flex:1; min-width:180px;">
                <input type="file" id="f-thumb-file" accept=".jpg,.jpeg,.png,.webp" hidden>
                <button type="button" class="btn btn-sm" id="btn-upload-thumb">이미지 업로드</button>
              </div>
              <img id="f-thumb-preview" class="preview-img" src="" alt="대표 이미지 미리보기" hidden>
            </div>

            <div class="field">
              <label>추가 갤러리 이미지</label>
              <div class="upload-box">
                <input type="file" id="f-gallery-file" accept=".jpg,.jpeg,.png,.webp" multiple hidden>
                <button type="button" class="btn btn-sm" id="btn-upload-gallery">+ 갤러리 이미지 추가</button>
              </div>
              <div class="gallery-list" id="gallery-list"></div>
            </div>

            <div class="field">
              <label for="f-summary">프로젝트 개요 (Summary)</label>
              <textarea id="f-summary" rows="3"></textarea>
            </div>

            <div class="row-2">
              <div class="field">
                <label for="f-challenge">과제 (Challenge)</label>
                <textarea id="f-challenge" rows="3"></textarea>
              </div>
              <div class="field">
                <label for="f-solution">해결책 (Solution)</label>
                <textarea id="f-solution" rows="3"></textarea>
              </div>
            </div>

            <div class="field">
              <label for="f-deliverables">제공 항목 (쉼표로 구분)</label>
              <input type="text" id="f-deliverables" placeholder="예: 360° 파노라마 영상, 3D 애니메이션, 현장 튜닝">
            </div>

            <div class="field">
              <label for="f-video">영상 (YouTube/Vimeo 링크 또는 로컬 업로드 · 30MB 이하)</label>
              <div class="upload-box">
                <input type="text" id="f-video" placeholder="assets/videos/... 또는 https://..." style="flex:1; min-width:180px;">
                <input type="file" id="f-video-file" accept=".mp4,.webm,.mov" hidden>
                <button type="button" class="btn btn-sm" id="btn-upload-video">동영상 업로드</button>
              </div>
              <span class="mono">mp4, webm, mov · 최대 30MB (고용량·긴 영상은 YouTube/Vimeo 링크 권장)</span>
              <video id="f-video-preview" class="preview-video" controls playsinline muted preload="metadata" hidden></video>
              <div id="f-video-yt-wrap" class="preview-video-embed" hidden>
                <iframe id="f-video-yt-frame" title="YouTube 미리보기" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe>
              </div>
            </div>

            <div class="form-footer">
              <button type="submit" class="btn btn-primary" id="btn-save">저장하기</button>
              <button type="button" class="btn" id="btn-reset">초기화</button>
            </div>
          </form>
        </div>
      </section>

      <!-- 탭 2: Videos 관리 -->
      <section id="tab-videos" class="grid-2" hidden>
        <div class="panel">
          <div class="panel-head">
            <h2>등록된 Videos (<span id="video-count-badge">0</span>)</h2>
            <button type="button" class="btn btn-primary btn-sm" id="btn-video-new">+ 새 동영상</button>
          </div>
          <div class="item-list" id="videos-admin-list"></div>
        </div>

        <div class="panel">
          <div class="panel-head">
            <h2 id="video-form-mode-title">새 동영상 추가</h2>
            <span class="mono" id="video-editing-id-label">NEW</span>
          </div>

          <form id="video-form">
            <input type="hidden" id="vf-id">

            <div class="field">
              <label for="vf-title">영상 제목 *</label>
              <input type="text" id="vf-title" required placeholder="예: 2026 인트로비전 쇼릴">
            </div>

            <div class="row-2">
              <div class="field">
                <label for="vf-category">분류</label>
                <input type="text" id="vf-category" placeholder="예: EXHIBITION / PR / CONCERT">
              </div>
              <div class="field">
                <label for="vf-year">연도</label>
                <input type="text" id="vf-year" placeholder="2026">
              </div>
            </div>

            <div class="field">
              <label for="vf-url">동영상 (YouTube 링크 또는 로컬 업로드 · 30MB 이하) *</label>
              <div class="upload-box">
                <input type="text" id="vf-url" required placeholder="https://youtu.be/... 또는 assets/videos/..." style="flex:1; min-width:180px;">
                <input type="file" id="vf-video-file" accept=".mp4,.webm,.mov" hidden>
                <button type="button" class="btn btn-sm" id="btn-vf-upload-video">동영상 업로드</button>
              </div>
              <span class="mono">mp4, webm, mov · 최대 30MB (고용량·긴 영상은 YouTube 링크 권장)</span>
              <video id="vf-video-preview" class="preview-video" controls playsinline muted preload="metadata" hidden></video>
              <div id="vf-yt-wrap" class="preview-video-embed" hidden>
                <iframe id="vf-yt-frame" title="YouTube 미리보기" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe>
              </div>
            </div>

            <div class="field">
              <label for="vf-thumb">커스텀 썸네일 (선택 · YouTube는 자동 생성)</label>
              <div class="upload-box">
                <input type="text" id="vf-thumb" placeholder="assets/images/..." style="flex:1; min-width:180px;">
                <input type="file" id="vf-thumb-file" accept=".jpg,.jpeg,.png,.webp" hidden>
                <button type="button" class="btn btn-sm" id="btn-vf-upload-thumb">이미지 업로드</button>
              </div>
              <img id="vf-thumb-preview" class="preview-img" src="" alt="썸네일 미리보기" hidden>
            </div>

            <div class="field">
              <label for="vf-desc">간단 설명</label>
              <textarea id="vf-desc" rows="3" placeholder="영상에 대한 짧은 설명"></textarea>
            </div>

            <div class="form-footer">
              <button type="submit" class="btn btn-primary">저장하기</button>
              <button type="button" class="btn" id="btn-vf-reset">초기화</button>
            </div>
          </form>
        </div>
      </section>

      <!-- 탭 3: 사이트 · 문의 설정 -->
      <section id="tab-settings" class="panel" hidden style="max-width:780px; margin:0 auto;">
        <div class="panel-head">
          <h2>사이트 및 정적 문의 폼 설정</h2>
          <span class="mono">data/config.json</span>
        </div>

        <form id="settings-form">
          <fieldset style="margin-bottom:24px;padding:16px">
            <legend>첫 화면</legend>
            <label for="s-cover">촬영 현장 이미지</label>
            <input id="s-cover" type="text">
            <input id="s-cover-file" type="file" accept="image/*" aria-label="촬영 현장 이미지 업로드">
            <p>이어지는 대표작을 순서대로 선택하세요.</p>
            <div id="s-scenes"></div>
            <label for="s-reel">쇼릴 (MP4 또는 WebM, 최대 30MB)</label>
            <input id="s-reel" type="text" placeholder="assets/videos/... 또는 영상 파일 URL">
            <input id="s-reel-file" type="file" accept=".mp4,.webm" aria-label="쇼릴 업로드">
            <p>쇼릴을 등록하면 슬라이드 대신 영상이 표시됩니다. 슬라이드로 돌아가려면 영상 경로를 비우고 저장하세요.</p>
          </fieldset>
          <div class="row-2">
            <div class="field">
              <label for="s-phone">대표 전화</label>
              <input type="text" id="s-phone">
            </div>
            <div class="field">
              <label for="s-mobile">휴대전화 / 직통</label>
              <input type="text" id="s-mobile">
            </div>
          </div>

          <div class="row-2">
            <div class="field">
              <label for="s-email">대표 이메일</label>
              <input type="email" id="s-email">
            </div>
            <div class="field">
              <label for="s-website">웹사이트 주소</label>
              <input type="text" id="s-website">
            </div>
          </div>

          <div class="field">
            <label for="s-form-endpoint">문의 전송 엔드포인트 (기본: contact_mail.php)</label>
            <input type="text" id="s-form-endpoint" placeholder="contact_mail.php">
            <span class="mono">Cafe24 PHP 호스팅에서는 contact_mail.php와 contact_mail_config.php를 함께 업로드해 사용합니다.</span>
          </div>

          <div class="field">
            <label for="s-clients">함께한 파트너 목록 (한 줄에 하나씩)</label>
            <textarea id="s-clients" rows="8"></textarea>
          </div>

          <div class="form-footer">
            <button type="submit" class="btn btn-primary">설정 저장하기</button>
          </div>
        </form>
      </section>
    </main>
  </div>

  <!-- 삭제 확인 모달 -->
  <dialog id="delete-dialog" aria-labelledby="delete-title">
    <h2 id="delete-title" style="margin:0 0 0.5rem; font-size:1.15rem;">프로젝트 삭제</h2>
    <p id="delete-desc" style="margin:0; font-size:0.92rem; color:#555;"></p>
    <form method="dialog" class="dialog-actions">
      <button value="cancel" class="btn btn-sm" autofocus>취소</button>
      <button value="confirm" class="btn btn-primary btn-sm">삭제</button>
    </form>
  </dialog>

  <div class="toast" id="toast" role="status" aria-live="polite" hidden></div>

  <script>
    (() => {
      const API = 'api.php';
      let csrfToken = '';
      let items = [];
      let videoItems = [];
      let siteConfig = {};
      let currentGallery = [];
      let currentCredits = [];
      let deleteTargetId = null;
      let toastTimer = null;

      const $ = (id) => document.getElementById(id);

      const esc = (s) => String(s ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

      const toast = (msg) => {
        const el = $('toast');
        el.textContent = msg;
        el.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.hidden = true; }, 2800);
      };

      const fetchJson = async (action, options = {}) => {
        const headers = { ...(options.headers || {}) };
        if (csrfToken) headers['X-CSRF-Token'] = csrfToken;
        const res = await fetch(`${API}?action=${encodeURIComponent(action)}`, {
          credentials: 'same-origin',
          ...options,
          headers,
        });
        const data = await res.json().catch(() => ({}));
        if (res.status === 401 && action !== 'login' && action !== 'me') {
          showLogin();
          throw new Error(data.error || '세션이 만료되었습니다. 다시 로그인해 주세요.');
        }
        if (!res.ok) throw new Error(data.error || '요청 처리 중 오류가 발생했습니다.');
        return data;
      };

      const showLogin = (msg = '') => {
        $('admin-app').hidden = true;
        $('login-screen').hidden = false;
        const m = $('login-msg');
        if (msg) {
          m.textContent = msg;
          m.hidden = false;
        } else {
          m.hidden = true;
        }
      };

      const showApp = () => {
        $('login-screen').hidden = true;
        $('admin-app').hidden = false;
      };

      const loadAll = async () => {
        const [cfg, list, vlist] = await Promise.all([
          fetchJson('config'),
          fetchJson('portfolio'),
          fetchJson('videos'),
        ]);
        siteConfig = cfg || {};
        items = Array.isArray(list) ? list : [];
        videoItems = Array.isArray(vlist) ? vlist : [];
        renderCategories();
        renderList();
        renderVideoList();
        fillSettingsForm();
      };

      const renderCategories = () => {
        const cats = (siteConfig.categories || ['EXHIBITION', 'MAPPING & 360', 'INTERACTIVE', 'PR & FILM', '3D & CG'])
          .filter((c) => c !== 'ALL');
        $('f-category').innerHTML = cats.map((c) => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
      };

      const renderList = () => {
        $('count-badge').textContent = String(items.length);
        const activeId = $('f-id').value;
        $('portfolio-list').innerHTML = items.map((item, idx) => `
          <div class="item-card ${item.id === activeId ? 'active' : ''}" data-id="${esc(item.id)}">
            <img class="item-thumb" src="../${esc(item.thumbnail || '')}" alt="" onerror="this.style.visibility='hidden'">
            <div class="item-info">
              <h3>${idx + 1}. ${esc(item.title)}</h3>
              <p>${esc(item.category)} · ${esc(item.client || '-')} · ${esc(item.year || '-')}</p>
            </div>
            <div class="item-actions">
              <button type="button" class="btn btn-sm" data-act="up" ${idx === 0 ? 'disabled' : ''}>↑</button>
              <button type="button" class="btn btn-sm" data-act="down" ${idx === items.length - 1 ? 'disabled' : ''}>↓</button>
              <button type="button" class="btn btn-sm" data-act="edit">수정</button>
              <button type="button" class="btn btn-sm btn-danger" data-act="delete">삭제</button>
            </div>
          </div>
        `).join('');
      };

      const renderGallery = () => {
        $('gallery-list').innerHTML = currentGallery.map((path, i) => `
          <div class="gallery-chip">
            <img src="../${esc(path)}" alt="갤러리 ${i + 1}">
            <button type="button" data-gidx="${i}" aria-label="이미지 제거">✕</button>
          </div>
        `).join('');
      };

      const updateThumbPreview = () => {
        const val = $('f-thumbnail').value.trim();
        const img = $('f-thumb-preview');
        if (val) {
          img.src = `../${val}`;
          img.hidden = false;
        } else {
          img.hidden = true;
        }
      };

      const extractYouTubeId = (url) => {
        if (!url) return '';
        const m = url.match(/(?:youtube\.com\/(?:watch\?.*?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i);
        return m ? m[1] : '';
      };

      const updateVideoPreview = () => {
        const val = $('f-video').value.trim();
        const vid = $('f-video-preview');
        const ytWrap = $('f-video-yt-wrap');
        const ytFrame = $('f-video-yt-frame');
        const ytId = extractYouTubeId(val);

        if (ytId) {
          vid.pause();
          vid.removeAttribute('src');
          vid.load();
          vid.hidden = true;
          ytFrame.src = `https://www.youtube-nocookie.com/embed/${ytId}?rel=0`;
          ytWrap.hidden = false;
        } else if (val && /\.(mp4|webm|mov|m4v)(\?|#|$)/i.test(val)) {
          ytFrame.removeAttribute('src');
          ytWrap.hidden = true;
          vid.src = val.startsWith('http') ? val : `../${val}`;
          vid.hidden = false;
        } else {
          vid.pause();
          vid.removeAttribute('src');
          vid.load();
          vid.hidden = true;
          ytFrame.removeAttribute('src');
          ytWrap.hidden = true;
        }
      };

      const resetForm = () => {
        $('portfolio-form').reset();
        $('f-id').value = '';
        $('f-year').value = String(new Date().getFullYear());
        $('form-mode-title').textContent = '새 프로젝트 추가';
        $('editing-id-label').textContent = 'NEW';
        currentGallery = [];
        currentCredits = [];
        renderGallery();
        updateThumbPreview();
        updateVideoPreview();
        renderList();
      };

      const fillForm = (item) => {
        $('f-id').value = item.id || '';
        $('f-title').value = item.title || '';
        $('f-subtitle').value = item.subtitle || '';
        $('f-category').value = item.category || 'EXHIBITION';
        $('f-year').value = item.year || '';
        $('f-client').value = item.client || '';
        $('f-thumbnail').value = item.thumbnail || '';
        $('f-summary').value = item.summary || '';
        $('f-challenge').value = item.challenge || '';
        $('f-solution').value = item.solution || '';
        $('f-deliverables').value = (item.deliverables || []).join(', ');
        $('f-video').value = item.videoUrl || '';
        currentGallery = Array.isArray(item.gallery) ? [...item.gallery] : [];
        currentCredits = Array.isArray(item.credits) ? [...item.credits] : [];
        $('form-mode-title').textContent = '프로젝트 수정';
        $('editing-id-label').textContent = item.id;
        renderGallery();
        updateThumbPreview();
        updateVideoPreview();
        renderList();
      };

      const uploadFile = async (file) => {
        const fd = new FormData();
        fd.append('file', file);
        const res = await fetch(`${API}?action=upload`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: csrfToken ? { 'X-CSRF-Token': csrfToken } : {},
          body: fd,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || '업로드 실패');
        return data.path;
      };

      const fillSettingsForm = () => {
        const c = siteConfig.company || {};
        const inq = siteConfig.inquiry || {};
        $('s-cover').value = c.heroImage || '';
        $('s-reel').value = c.showreel || '';
        $('s-scenes').replaceChildren();
        for (let i = 0; i < 3; i++) {
          const select = document.createElement('select');
          select.setAttribute('aria-label', '대표작 ' + (i + 1));
          select.add(new Option('선택 안 함', ''));
          items.forEach(item => select.add(new Option(item.title, item.id)));
          select.value = c.heroProjects?.[i] || '';
          $('s-scenes').append(select);
        }
        $('s-phone').value = c.phone || '';
        $('s-mobile').value = c.mobile || '';
        $('s-email').value = c.email || '';
        $('s-website').value = c.website || '';
        $('s-form-endpoint').value = inq.formEndpoint || 'contact_mail.php';
        $('s-clients').value = (siteConfig.clients || []).join('\n');
      };

      // 로그인
      $('login-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          const res = await fetchJson('login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ password: $('login-password').value }),
          });
          csrfToken = res.csrfToken || '';
          $('login-password').value = '';
          showApp();
          await loadAll();
        } catch (err) {
          showLogin(err.message);
        }
      });

      // 로그아웃
      $('btn-logout').addEventListener('click', async () => {
        try { await fetchJson('logout', { method: 'POST' }); } catch (_) {}
        showLogin();
      });

      // 탭 전환
      document.querySelectorAll('.tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const target = btn.dataset.tab;
          document.querySelectorAll('.tab-btn').forEach((b) => b.setAttribute('aria-selected', String(b === btn)));
          $('tab-portfolio').hidden = target !== 'portfolio';
          $('tab-videos').hidden = target !== 'videos';
          $('tab-settings').hidden = target !== 'settings';
        });
      });

      // 리스트 액션
      $('portfolio-list').addEventListener('click', async (e) => {
        const btn = e.target.closest('button[data-act]');
        if (!btn) return;
        const card = btn.closest('.item-card');
        const id = card?.dataset.id;
        const idx = items.findIndex((x) => x.id === id);
        if (idx < 0) return;

        const act = btn.dataset.act;
        if (act === 'edit') {
          fillForm(items[idx]);
          return;
        }
        if (act === 'delete') {
          deleteTargetId = id;
          $('delete-desc').textContent = `"${items[idx].title}" 프로젝트를 정말 삭제하시겠습니까?`;
          $('delete-dialog').showModal();
          return;
        }
        if (act === 'up' || act === 'down') {
          const swapIdx = act === 'up' ? idx - 1 : idx + 1;
          if (swapIdx < 0 || swapIdx >= items.length) return;
          const copy = [...items];
          [copy[idx], copy[swapIdx]] = [copy[swapIdx], copy[idx]];
          try {
            items = await fetchJson('portfolio_reorder', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ ids: copy.map((x) => x.id) }),
            });
            renderList();
            toast('순서가 변경되었습니다.');
          } catch (err) {
            toast(err.message);
          }
        }
      });

      // 삭제 확인
      $('delete-dialog').addEventListener('close', async () => {
        const val = $('delete-dialog').returnValue;
        $('delete-dialog').returnValue = '';
        if (val !== 'confirm' || !deleteTargetId) return;
        try {
          await fetchJson('portfolio_delete', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: deleteTargetId }),
          });
          items = await fetchJson('portfolio');
          if ($('f-id').value === deleteTargetId) resetForm();
          else renderList();
          toast('프로젝트가 삭제되었습니다.');
        } catch (err) {
          toast(err.message);
        } finally {
          deleteTargetId = null;
        }
      });

      // 갤러리 삭제
      $('gallery-list').addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-gidx]');
        if (!btn) return;
        currentGallery.splice(Number(btn.dataset.gidx), 1);
        renderGallery();
      });

      // 이미지 업로드
      $('btn-upload-thumb').addEventListener('click', () => $('f-thumb-file').click());
      $('f-thumb-file').addEventListener('change', async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        try {
          const path = await uploadFile(file);
          $('f-thumbnail').value = path;
          updateThumbPreview();
          toast('대표 이미지가 업로드되었습니다.');
        } catch (err) {
          toast(err.message);
        } finally {
          e.target.value = '';
        }
      });

      $('f-thumbnail').addEventListener('input', updateThumbPreview);

      $('f-video').addEventListener('input', updateVideoPreview);
      $('btn-upload-video').addEventListener('click', () => $('f-video-file').click());
      $('s-cover-file').addEventListener('change', async e => {
        const file = e.target.files[0];
        if (!file) return;
        try { $('s-cover').value = await uploadFile(file); toast('이미지 업로드 완료. 설정을 저장하세요.'); }
        catch (err) { toast(err.message); }
        finally { e.target.value = ''; }
      });
      const handleVideoUpload = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const maxBytes = 30 * 1024 * 1024;
        if (file.size > maxBytes) {
          toast('동영상 용량은 최대 30MB 이하만 업로드할 수 있습니다.');
          e.target.value = '';
          return;
        }
        try {
          toast('동영상을 업로드 중입니다...');
          const fd = new FormData();
          fd.append('file', file);
          const res = await fetch(`${API}?action=upload_video`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: csrfToken ? { 'X-CSRF-Token': csrfToken } : {},
            body: fd,
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(data.error || '동영상 업로드 실패');
          if (e.target.id === 's-reel-file') $('s-reel').value = data.path;
          else {
            $('f-video').value = data.path;
            updateVideoPreview();
          }
          toast(`동영상 업로드 완료 (${data.sizeMB}MB)`);
        } catch (err) {
          toast(err.message);
        } finally {
          e.target.value = '';
        }
      };
      $('f-video-file').addEventListener('change', handleVideoUpload);
      $('s-reel-file').addEventListener('change', handleVideoUpload);

      $('btn-upload-gallery').addEventListener('click', () => $('f-gallery-file').click());
      $('f-gallery-file').addEventListener('change', async (e) => {
        const files = [...(e.target.files || [])];
        if (!files.length) return;
        try {
          for (const file of files) {
            const path = await uploadFile(file);
            currentGallery.push(path);
          }
          renderGallery();
          toast(`${files.length}장의 갤러리 이미지가 추가되었습니다.`);
        } catch (err) {
          toast(err.message);
        } finally {
          e.target.value = '';
        }
      });

      $('btn-new').addEventListener('click', resetForm);
      $('btn-reset').addEventListener('click', resetForm);

      // 포트폴리오 저장
      $('portfolio-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = $('f-id').value.trim();
        const payload = {
          id,
          title: $('f-title').value.trim(),
          subtitle: $('f-subtitle').value.trim(),
          category: $('f-category').value,
          year: $('f-year').value.trim(),
          client: $('f-client').value.trim(),
          thumbnail: $('f-thumbnail').value.trim(),
          gallery: currentGallery,
          summary: $('f-summary').value.trim(),
          challenge: $('f-challenge').value.trim(),
          solution: $('f-solution').value.trim(),
          deliverables: $('f-deliverables').value.split(',').map((s) => s.trim()).filter(Boolean),
          credits: currentCredits,
          videoUrl: $('f-video').value.trim(),
        };

        try {
          if (id) {
            await fetchJson('portfolio_update', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify(payload),
            });
            toast('프로젝트가 수정되었습니다.');
          } else {
            const created = await fetchJson('portfolio_create', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify(payload),
            });
            $('f-id').value = created.id;
            $('form-mode-title').textContent = '프로젝트 수정';
            $('editing-id-label').textContent = created.id;
            toast('새 프로젝트가 추가되었습니다.');
          }
          items = await fetchJson('portfolio');
          renderList();
        } catch (err) {
          toast(err.message);
        }
      });

      // 설정 저장
      $('settings-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const updated = {
          ...siteConfig,
          company: {
            ...(siteConfig.company || {}),
            heroImage: $('s-cover').value.trim() || 'assets/images/p05_img00.jpg',
            heroProjects: Array.from($('s-scenes').children, el => el.value).filter(Boolean),
            showreel: $('s-reel').value.trim(),
            phone: $('s-phone').value.trim(),
            mobile: $('s-mobile').value.trim(),
            email: $('s-email').value.trim(),
            website: $('s-website').value.trim(),
          },
          inquiry: {
            ...(siteConfig.inquiry || {}),
            formEndpoint: $('s-form-endpoint').value.trim() || 'contact_mail.php',
            fallbackEmail: $('s-email').value.trim() || 'procam@naver.com',
          },
          clients: $('s-clients').value.split('\n').map((s) => s.trim()).filter(Boolean),
        };

        try {
          siteConfig = await fetchJson('config_save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(updated),
          });
          toast('사이트 설정이 저장되었습니다.');
        } catch (err) {
          toast(err.message);
        }
      });

      // Videos 관리
      const renderVideoList = () => {
        $('video-count-badge').textContent = String(videoItems.length);
        const activeId = $('vf-id').value;
        $('videos-admin-list').innerHTML = videoItems.length
          ? videoItems.map((v, idx) => {
              const ytId = extractYouTubeId(v.videoUrl);
              const thumb = v.thumbnail ? `../${esc(v.thumbnail)}` : (ytId ? `https://img.youtube.com/vi/${ytId}/hqdefault.jpg` : '');
              return `
          <div class="item-card ${v.id === activeId ? 'active' : ''}" data-vid="${esc(v.id)}">
            <img class="item-thumb" src="${thumb}" alt="" onerror="this.style.visibility='hidden'">
            <div class="item-info">
              <h3>${idx + 1}. ${esc(v.title)}</h3>
              <p>${esc(v.category || 'VIDEO')} · ${esc(v.year || '-')}</p>
            </div>
            <div class="item-actions">
              <button type="button" class="btn btn-sm" data-vact="up" ${idx === 0 ? 'disabled' : ''}>↑</button>
              <button type="button" class="btn btn-sm" data-vact="down" ${idx === videoItems.length - 1 ? 'disabled' : ''}>↓</button>
              <button type="button" class="btn btn-sm" data-vact="edit">수정</button>
              <button type="button" class="btn btn-sm btn-danger" data-vact="delete">삭제</button>
            </div>
          </div>`;
            }).join('')
          : '<p class="mono" style="margin:0.5rem 0;">등록된 동영상이 없습니다. 오른쪽 폼에서 추가해 주세요.</p>';
      };

      const updateVfMediaPreview = () => {
        const val = $('vf-url').value.trim();
        const vid = $('vf-video-preview');
        const ytWrap = $('vf-yt-wrap');
        const ytFrame = $('vf-yt-frame');
        const ytId = extractYouTubeId(val);
        if (ytId) {
          vid.pause(); vid.removeAttribute('src'); vid.load(); vid.hidden = true;
          ytFrame.src = `https://www.youtube-nocookie.com/embed/${ytId}?rel=0`;
          ytWrap.hidden = false;
        } else if (val && /\.(mp4|webm|mov|m4v)(\?|#|$)/i.test(val)) {
          ytFrame.removeAttribute('src'); ytWrap.hidden = true;
          vid.src = val.startsWith('http') ? val : `../${val}`;
          vid.hidden = false;
        } else {
          vid.pause(); vid.removeAttribute('src'); vid.load(); vid.hidden = true;
          ytFrame.removeAttribute('src'); ytWrap.hidden = true;
        }
      };

      const updateVfThumbPreview = () => {
        const val = $('vf-thumb').value.trim();
        const img = $('vf-thumb-preview');
        if (val) { img.src = `../${val}`; img.hidden = false; } else { img.hidden = true; }
      };

      const resetVideoForm = () => {
        $('video-form').reset();
        $('vf-id').value = '';
        $('vf-year').value = String(new Date().getFullYear());
        $('video-form-mode-title').textContent = '새 동영상 추가';
        $('video-editing-id-label').textContent = 'NEW';
        updateVfMediaPreview();
        updateVfThumbPreview();
        renderVideoList();
      };

      const fillVideoForm = (v) => {
        $('vf-id').value = v.id || '';
        $('vf-title').value = v.title || '';
        $('vf-category').value = v.category || '';
        $('vf-year').value = v.year || '';
        $('vf-url').value = v.videoUrl || '';
        $('vf-thumb').value = v.thumbnail || '';
        $('vf-desc').value = v.desc || '';
        $('video-form-mode-title').textContent = '동영상 수정';
        $('video-editing-id-label').textContent = v.id;
        updateVfMediaPreview();
        updateVfThumbPreview();
        renderVideoList();
      };

      $('btn-video-new').addEventListener('click', resetVideoForm);
      $('btn-vf-reset').addEventListener('click', resetVideoForm);
      $('vf-url').addEventListener('input', updateVfMediaPreview);
      $('vf-thumb').addEventListener('input', updateVfThumbPreview);

      $('btn-vf-upload-video').addEventListener('click', () => $('vf-video-file').click());
      $('vf-video-file').addEventListener('change', async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        if (file.size > 30 * 1024 * 1024) {
          toast('동영상 용량은 최대 30MB 이하만 업로드할 수 있습니다.');
          e.target.value = '';
          return;
        }
        try {
          toast('동영상을 업로드 중입니다...');
          const fd = new FormData();
          fd.append('file', file);
          const res = await fetch(`${API}?action=upload_video`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: csrfToken ? { 'X-CSRF-Token': csrfToken } : {},
            body: fd,
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(data.error || '동영상 업로드 실패');
          $('vf-url').value = data.path;
          updateVfMediaPreview();
          toast(`동영상 업로드 완료 (${data.sizeMB}MB)`);
        } catch (err) {
          toast(err.message);
        } finally {
          e.target.value = '';
        }
      });

      $('btn-vf-upload-thumb').addEventListener('click', () => $('vf-thumb-file').click());
      $('vf-thumb-file').addEventListener('change', async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        try {
          const path = await uploadFile(file);
          $('vf-thumb').value = path;
          updateVfThumbPreview();
          toast('썸네일 이미지가 업로드되었습니다.');
        } catch (err) {
          toast(err.message);
        } finally {
          e.target.value = '';
        }
      });

      $('videos-admin-list').addEventListener('click', async (e) => {
        const btn = e.target.closest('button[data-vact]');
        if (!btn) return;
        const id = btn.closest('.item-card')?.dataset.vid;
        const idx = videoItems.findIndex((x) => x.id === id);
        if (idx < 0) return;
        const act = btn.dataset.vact;
        if (act === 'edit') { fillVideoForm(videoItems[idx]); return; }
        if (act === 'delete') {
          if (!confirm(`"${videoItems[idx].title}" 동영상을 삭제하시겠습니까?`)) return;
          try {
            await fetchJson('video_delete', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ id }),
            });
            videoItems = await fetchJson('videos');
            if ($('vf-id').value === id) resetVideoForm(); else renderVideoList();
            toast('동영상이 삭제되었습니다.');
          } catch (err) { toast(err.message); }
          return;
        }
        if (act === 'up' || act === 'down') {
          const swapIdx = act === 'up' ? idx - 1 : idx + 1;
          if (swapIdx < 0 || swapIdx >= videoItems.length) return;
          const copy = [...videoItems];
          [copy[idx], copy[swapIdx]] = [copy[swapIdx], copy[idx]];
          try {
            videoItems = await fetchJson('video_reorder', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ ids: copy.map((x) => x.id) }),
            });
            renderVideoList();
            toast('영상 순서가 변경되었습니다.');
          } catch (err) { toast(err.message); }
        }
      });

      $('video-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = $('vf-id').value.trim();
        const payload = {
          id,
          title: $('vf-title').value.trim(),
          category: $('vf-category').value.trim(),
          year: $('vf-year').value.trim(),
          videoUrl: $('vf-url').value.trim(),
          thumbnail: $('vf-thumb').value.trim(),
          desc: $('vf-desc').value.trim(),
        };
        try {
          if (id) {
            await fetchJson('video_update', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify(payload),
            });
            toast('동영상이 수정되었습니다.');
          } else {
            const created = await fetchJson('video_create', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify(payload),
            });
            $('vf-id').value = created.id;
            $('video-form-mode-title').textContent = '동영상 수정';
            $('video-editing-id-label').textContent = created.id;
            toast('새 동영상이 추가되었습니다.');
          }
          videoItems = await fetchJson('videos');
          renderVideoList();
        } catch (err) {
          toast(err.message);
        }
      });

      // 초기 인증 상태 확인
      fetchJson('me')
        .then(async (info) => {
          csrfToken = info.csrfToken || '';
          if (info.authenticated) {
            showApp();
            await loadAll();
          } else if (info.configured === false) {
            showLogin('admin/auth_config.php의 기본 비밀번호를 변경한 후 로그인하세요.');
          } else {
            showLogin();
          }
        })
        .catch((err) => showLogin(err.message));
    })();
  </script>
</body>
</html>
