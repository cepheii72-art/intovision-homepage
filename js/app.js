/* ==========================================================================
   INTROVISION 2026 — Main Application Script
   - 외부 JSON(data/config.json, data/portfolio.json) 기반 동적 렌더링
   - 네이티브 <dialog> 상세 모달 + closedby 폴백
   - 정적 웹 문의 폼 (Formspree 설정 시 AJAX, 미설정 시 mailto + 원클릭 복사)
   - :user-invalid ARIA 동기화 및 GSAP 애니메이션(안전한 폴백 포함)
   ========================================================================== */

(() => {
  'use strict';

  const state = {
    config: null,
    portfolio: [],
    activeCategory: 'ALL',
    searchQuery: '',
    currentProject: null,
  };

  let toastTimer = null;

  // 유틸: 안전한 HTML 이스케이프
  const escapeHtml = (value) =>
    String(value ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#39;');

  // 유틸: 토스트 표시
  const showToast = (message) => {
    const toast = document.getElementById('toast');
    if (!toast) return;
    toast.textContent = message;
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toast.hidden = true;
    }, 3200);
  };

  // 유틸: 클립보드 복사
  const copyText = async (text, successMsg) => {
    try {
      await navigator.clipboard.writeText(text);
      showToast(successMsg);
    } catch {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
      showToast(successMsg);
    }
  };

  // =========================================================================
  // 1. 설정 및 데이터 로드
  // =========================================================================
  const loadData = async () => {
    const bust = `?t=${Date.now()}`;
    const [configRes, portfolioRes] = await Promise.all([
      fetch(`data/config.json${bust}`),
      fetch(`data/portfolio.json${bust}`),
    ]);

    if (!configRes.ok || !portfolioRes.ok) {
      throw new Error('설정 또는 포트폴리오 데이터를 불러오지 못했습니다.');
    }

    const config = await configRes.json();
    const portfolio = await portfolioRes.json();

    state.config = config || {};
    state.portfolio = Array.isArray(portfolio)
      ? [...portfolio].sort((a, b) => (a.order ?? 999) - (b.order ?? 999))
      : [];
  };

  // =========================================================================
  // 2. 페이지 기본 정보 렌더링
  // =========================================================================
  const renderCompanyInfo = () => {
    const c = state.config?.company;
    if (!c) return;

    const setText = (id, val) => {
      const el = document.getElementById(id);
      if (el && val) el.textContent = val;
    };

    const currentYear = new Date().getFullYear();
    setText('metric-since', c.founded);
    setText('footer-year', String(currentYear));
    setText('metric-projects', String(state.portfolio.length));
    setText('metric-clients', `${(state.config.clients || []).length}+`);

    setText('ceo-role', c.ceoRole);
    setText('ceo-name', c.ceo);
    setText('ceo-career', c.ceoCareer);

    const heroImg = document.getElementById('hero-image');
    if (heroImg && c.heroImage) heroImg.src = c.heroImage;
    const ceoImg = document.getElementById('ceo-image');
    if (ceoImg && c.ceoImage) ceoImg.src = c.ceoImage;

    // 연락처
    const phoneEl = document.getElementById('contact-phone');
    if (phoneEl && c.phone) {
      phoneEl.textContent = c.phone;
      phoneEl.href = `tel:${c.phone}`;
    }
    const mobileEl = document.getElementById('contact-mobile');
    if (mobileEl && c.mobile) {
      mobileEl.textContent = c.mobile;
      mobileEl.href = `tel:${c.mobile}`;
    }
    const quickCallEl = document.getElementById('quick-call-btn');
    if (quickCallEl && (c.mobile || c.phone)) {
      quickCallEl.href = `tel:${c.mobile || c.phone}`;
    }
    const emailEl = document.getElementById('contact-email');
    if (emailEl && c.email) {
      emailEl.textContent = c.email;
      emailEl.href = `mailto:${c.email}`;
    }
    setText('contact-web', c.website);

    // 문의 모드 안내
    const modeDesc = document.getElementById('inquiry-mode-desc');
    if (modeDesc) {
      const targetEmail = c.email || 'procam@naver.com';
      const maxMb = state.config?.inquiry?.maxAttachmentMB || 10;
      modeDesc.textContent = `문의 내용과 첨부 파일은 담당자 이메일(${targetEmail})로 전송됩니다. 첨부 파일은 총 ${maxMb}MB까지 보낼 수 있습니다.`;
    }
  };

  const renderCapabilities = () => {
    const container = document.getElementById('capabilities-list');
    const items = state.config?.capabilities;
    if (!container || !Array.isArray(items)) return;

    container.innerHTML = items
      .map(
        (item) => `
      <article class="capability-row reveal-up">
        <div class="cap-media">
          <img src="${escapeHtml(item.image || '')}" alt="${escapeHtml(item.titleKo || item.titleEn)}" loading="lazy">
        </div>
        <div class="cap-titles">
          <h3>${escapeHtml(item.titleEn)}</h3>
          <span>${escapeHtml(item.titleKo)}</span>
        </div>
        <p class="cap-desc">${escapeHtml(item.desc)}</p>
      </article>`
      )
      .join('');
  };

  const PROCESS_ICONS = {
    handshake: '<i class="fi fi-rr-handshake" aria-hidden="true"></i>',
    checklist: '<i class="fi fi-rr-clipboard-list-check" aria-hidden="true"></i>',
    script: '<i class="fi fi-rr-file-edit" aria-hidden="true"></i>',
    camera: '<i class="fi fi-rr-camera-movie" aria-hidden="true"></i>',
    editing: '<i class="fi fi-rr-photo-film-music" aria-hidden="true"></i>'
  };

  const PHASE_LABELS = {
    pre: 'Pre-Production',
    prod: 'Production',
    post: 'Post-Production'
  };

  const renderProcess = () => {
    const timeline = document.getElementById('process-timeline');
    const items = state.config?.processTimeline;

    if (timeline && Array.isArray(items) && items.length) {
      const renderNodeHtml = (step, idx) => {
        const iconSvg = PROCESS_ICONS[step.icon] || '';
        const isCircle = step.style === 'circle-red' || step.style === 'circle-white';
        const marker = isCircle
          ? `<span class="tl-circle tl-${escapeHtml(step.style)}">${iconSvg}</span>`
          : `<span class="tl-dot tl-${escapeHtml(step.style)}" aria-hidden="true"></span>`;

        const content = `
          <div class="tl-copy">
            <h3>${escapeHtml(step.title)}</h3>
            <p>${escapeHtml(step.desc)}</p>
          </div>`;

        return `
          <article class="tl-item tl-pos-${escapeHtml(step.position || 'bottom')} reveal-up" data-phase="${escapeHtml(step.phase || 'pre')}">
            <div class="tl-slot tl-slot-top">${step.position === 'top' ? content : ''}</div>
            <div class="tl-axis">
              ${marker}
            </div>
            <div class="tl-slot tl-slot-bottom">${step.position !== 'top' ? content : ''}</div>
          </article>`;
      };

      const preItems = items.slice(0, 4);
      const prodItems = items.slice(4, 7);
      const postItems = items.slice(7);

      const buildRow = (group, stageNum, labelKo, labelEn) => {
        if (!group.length) return '';
        return `
          <div class="tl-band">
            <div class="tl-band-head">
              <div class="tl-band-title">
                <span class="tl-band-num">${escapeHtml(stageNum)}</span>
                <strong>${escapeHtml(labelKo)}</strong>
              </div>
              <span class="mono">${escapeHtml(labelEn)}</span>
            </div>
            <div class="tl-track" style="grid-template-columns: repeat(${group.length}, minmax(0, 1fr));">
              ${group.map((step) => renderNodeHtml(step)).join('')}
            </div>
          </div>`;
      };

      timeline.innerHTML =
        buildRow(preItems, '1', '기획과 준비', 'PRE-PRODUCTION') +
        buildRow(prodItems, '2', '시나리오와 촬영', 'PRODUCTION') +
        buildRow(postItems, '3', '후반 작업과 납품', 'POST-PRODUCTION');
      return;
    }

    const container = document.getElementById('process-grid');
    const fallback = state.config?.process;
    if (!container || !Array.isArray(fallback)) return;
    container.hidden = false;
    container.innerHTML = fallback
      .map(
        (step) => `
      <article class="process-card reveal-up">
        <div class="process-head">
          <span class="process-step mono">${escapeHtml(step.step)}</span>
          <span class="process-phase mono">${escapeHtml(step.phase)}</span>
        </div>
        <h3>${escapeHtml(step.title)}</h3>
        <p>${escapeHtml(step.desc)}</p>
        <ul class="process-items">
          ${(step.items || []).map((li) => `<li>${escapeHtml(li)}</li>`).join('')}
        </ul>
      </article>`
      )
      .join('');
  };

  const renderClients = () => {
    const container = document.getElementById('clients-grid');
    const clients = state.config?.clients;
    if (!container || !Array.isArray(clients)) return;

    const toggle = document.getElementById('clients-toggle');
    const logos = new Map([
      ['시화호조력문화관 (K-water)', 'kwater.png'],
      ['한국전력연구원', 'kepco'],
      ['신한은행', 'shinhan.png'],
      ['LG U+', 'lgu.png'],
      ['한국지역난방공사', 'kdhc.png'],
      ['신원 (베스티벨리)', 'shinwon.png'],
      ['국립경찰대학교', 'police.png'],
      ['군산시청', 'gunsan.png'],
      ['스포츠안전재단', 'sports'],
      ['한국스카우트연맹', 'scout'],
    ]);
    const featured = [...logos.keys()];
    const ordered = [...new Set([...featured.filter(name => clients.includes(name)), ...clients])];
    const limit = featured.length;
    toggle.hidden = ordered.length <= limit;
    function display(expanded) {
      toggle.setAttribute('aria-expanded', String(expanded));
      toggle.textContent = expanded ? '접기 −' : '전체 보기 (' + ordered.length + ') +';
      container.classList.toggle('expanded', expanded);
      const names = expanded ? clients : ordered.slice(0, limit);
      container.innerHTML = names.map(name => {
        const file = logos.get(name);
        if (expanded || !file) return '<li>' + escapeHtml(name) + '</li>';
        const logo = !file.endsWith('.png') ? document.getElementById(file + '-logo').innerHTML
          : '<img src="assets/images/client-' + file + '" alt="">';
        return '<li class="client-brand">' + logo + '<span>' + escapeHtml(name) + '</span></li>';
      }).join('');
    }
    toggle.onclick = () => display(toggle.getAttribute('aria-expanded') !== 'true');
    display(false);
  };

  const populateInquirySelects = () => {
    const typeSelect = document.getElementById('inq-type');
    const budgetSelect = document.getElementById('inq-budget');
    const inq = state.config?.inquiry || {};

    if (typeSelect && Array.isArray(inq.projectTypes)) {
      typeSelect.innerHTML =
        '<option value="">분야를 선택해 주세요</option>' +
        inq.projectTypes.map((t) => `<option value="${escapeHtml(t)}">${escapeHtml(t)}</option>`).join('');
    }
    if (budgetSelect && Array.isArray(inq.budgetRanges)) {
      budgetSelect.innerHTML = inq.budgetRanges
        .map((b) => `<option value="${escapeHtml(b)}">${escapeHtml(b)}</option>`)
        .join('');
    }
  };

  // =========================================================================
  // 3. 포트폴리오 필터 & 그리드
  // =========================================================================
  const renderFilterTabs = () => {
    const container = document.getElementById('filter-tabs');
    const categories = state.config?.categories || ['ALL'];
    if (!container) return;

    container.innerHTML = categories
      .map(
        (cat) => `
      <button
        type="button"
        class="filter-btn"
        role="tab"
        data-category="${escapeHtml(cat)}"
        aria-selected="${cat === state.activeCategory ? 'true' : 'false'}"
      >${escapeHtml(cat)}</button>`
      )
      .join('');

    container.addEventListener('click', (e) => {
      const btn = e.target.closest('.filter-btn');
      if (!btn) return;
      state.activeCategory = btn.dataset.category || 'ALL';
      container.querySelectorAll('.filter-btn').forEach((b) => {
        b.setAttribute('aria-selected', b === btn ? 'true' : 'false');
      });
      renderWorks();
    });
  };

  const getFilteredPortfolio = () => {
    const q = state.searchQuery.trim().toLowerCase();
    return state.portfolio.filter((item) => {
      const matchCat = state.activeCategory === 'ALL' || item.category === state.activeCategory;
      if (!matchCat) return false;
      if (!q) return true;
      const haystack = [item.title, item.subtitle, item.client, item.category, item.summary]
        .join(' ')
        .toLowerCase();
      return haystack.includes(q);
    });
  };

  const renderWorks = () => {
    const grid = document.getElementById('works-grid');
    const empty = document.getElementById('works-empty');
    if (!grid || !empty) return;

    const list = getFilteredPortfolio();
    const moreWrap = document.getElementById('works-more');
    const moreBtn = document.getElementById('works-more-btn');
    const limit = parseInt(grid.dataset.limit || '0', 10);

    if (list.length === 0) {
      grid.innerHTML = '';
      empty.hidden = false;
      if (moreWrap) moreWrap.hidden = true;
      return;
    }

    empty.hidden = true;
    const hasLimit = Number.isFinite(limit) && limit > 0;
    const visible = hasLimit ? list.slice(0, limit) : list;

    if (moreWrap) {
      if (hasLimit && list.length > limit) {
        moreWrap.hidden = false;
        if (moreBtn) moreBtn.textContent = `포트폴리오 더보기 (${list.length}) →`;
      } else {
        moreWrap.hidden = true;
      }
    }

    grid.innerHTML = visible
      .map(
        (item) => `
      <button type="button" class="work-card" data-id="${escapeHtml(item.id)}">
        <div class="work-thumb">
          <img src="${escapeHtml(item.thumbnail)}" alt="${escapeHtml(item.title)}" loading="lazy">
          <span class="work-badge">${escapeHtml(item.category)}</span>
        </div>
        <div class="work-body">
          <div class="work-meta mono">
            <span>${escapeHtml(item.client)}</span>
            <span>${escapeHtml(item.year)}</span>
          </div>
          <h3 class="work-title">${escapeHtml(item.title)}</h3>
          <p class="work-subtitle">${escapeHtml(item.subtitle)}</p>
          <span class="work-cta">프로젝트 보기 →</span>
        </div>
      </button>`
      )
      .join('');
  };

  // =========================================================================
  // 4. 네이티브 <dialog> 상세 모달 + closedby 폴백
  // =========================================================================
  const setupProjectModal = () => {
    const dialog = document.getElementById('project-modal');
    const grid = document.getElementById('works-grid');
    const inquireBtn = document.getElementById('modal-inquire-btn');
    if (!dialog || !grid) return;

    // closedby="any" 미지원 브라우저(Safari 등) light-dismiss 폴백
    if (!('closedBy' in HTMLDialogElement.prototype)) {
      const outside = (e) => {
        const r = dialog.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      let pressedOutside = false;
      dialog.addEventListener('pointerdown', (e) => {
        pressedOutside = outside(e);
      });
      dialog.addEventListener('pointerup', (e) => {
        if (pressedOutside && outside(e)) dialog.close();
      });
    }

    // 닫힘 시 returnValue 초기화
    dialog.addEventListener('close', () => {
      dialog.returnValue = '';
    });

    // 카드 클릭 -> 모달 오픈
    grid.addEventListener('click', (e) => {
      const card = e.target.closest('.work-card');
      if (!card) return;
      const project = state.portfolio.find((p) => p.id === card.dataset.id);
      if (!project) return;
      openProjectModal(project);
    });

    // 유사 작업 문의하기 버튼
    if (inquireBtn) {
      inquireBtn.addEventListener('click', () => {
        const p = state.currentProject;
        dialog.close();
        if (!p) return;

        const refInput = document.getElementById('inq-ref');
        if (!refInput) {
          // 전용 포트폴리오 페이지(works.html)에서 메인 문의 폼으로 이동
          const qs = new URLSearchParams({ ref: `${p.title} (${p.year})` });
          if (p.category) qs.set('cat', p.category);
          window.location.href = `index.html?${qs.toString()}#contact`;
          return;
        }
        refInput.value = `${p.title} (${p.year})`;

        const typeSelect = document.getElementById('inq-type');
        if (typeSelect) {
          const catMap = {
            'MAPPING & 360': '3D 프로젝션 매핑',
            INTERACTIVE: '인터랙티브·반응형 미디어',
            EXHIBITION: '전시관·홍보관 콘텐츠',
            'PR & FILM': '기업·관공서 홍보영상',
            '3D & CG': '3D 애니메이션·CG',
          };
          const mapped = catMap[p.category];
          if (mapped) typeSelect.value = mapped;
        }

        document.getElementById('contact')?.scrollIntoView({ behavior: 'smooth' });
        setTimeout(() => document.getElementById('inq-name')?.focus(), 450);
      });
    }
  };

  const openProjectModal = (p) => {
    const dialog = document.getElementById('project-modal');
    if (!dialog) return;
    state.currentProject = p;

    document.getElementById('modal-category').textContent = `${p.category} · ${p.year}`;
    const heroImg = document.getElementById('modal-hero-img');
    heroImg.src = p.thumbnail || '';
    heroImg.alt = p.title || '';

    document.getElementById('modal-title').textContent = p.title || '';
    document.getElementById('modal-subtitle').textContent = p.subtitle || '';
    document.getElementById('modal-client').textContent = p.client || '-';
    document.getElementById('modal-year').textContent = p.year || '-';
    document.getElementById('modal-cat-detail').textContent = p.category || '-';
    document.getElementById('modal-summary').textContent = p.summary || '';
    document.getElementById('modal-challenge').textContent = p.challenge || '-';
    document.getElementById('modal-solution').textContent = p.solution || '-';

    const deliverablesEl = document.getElementById('modal-deliverables');
    deliverablesEl.innerHTML = (p.deliverables || []).map((d) => `<li>${escapeHtml(d)}</li>`).join('');

    const creditsWrap = document.getElementById('modal-credits-wrap');
    const creditsEl = document.getElementById('modal-credits');
    if (Array.isArray(p.credits) && p.credits.length > 0) {
      creditsWrap.hidden = false;
      creditsEl.innerHTML = p.credits
        .map((c) => `<div><dt>${escapeHtml(c.role)}</dt><dd>${escapeHtml(c.name)}</dd></div>`)
        .join('');
    } else {
      creditsWrap.hidden = true;
    }

    const galleryWrap = document.getElementById('modal-gallery-wrap');
    const galleryEl = document.getElementById('modal-gallery');
    const imgs = (p.gallery || []).filter(Boolean);
    if (imgs.length > 0) {
      galleryWrap.hidden = false;
      galleryEl.innerHTML = imgs
        .map((src, i) => `<img src="${escapeHtml(src)}" alt="${escapeHtml(p.title)} 이미지 ${i + 1}" loading="lazy">`)
        .join('');
    } else {
      galleryWrap.hidden = true;
    }

    const extractYouTubeId = (url) => {
      if (!url) return '';
      const m = url.match(/(?:youtube\.com\/(?:watch\?.*?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i);
      return m ? m[1] : '';
    };

    const videoWrap = document.getElementById('modal-video-wrap');
    const videoPlayer = document.getElementById('modal-video-player');
    const videoEmbed = document.getElementById('modal-video-embed');
    const videoIframe = document.getElementById('modal-video-iframe');
    const videoLink = document.getElementById('modal-video-link');
    const videoUrl = (p.videoUrl || '').trim();
    const isLocalVideo = /\.(mp4|webm|mov|m4v)(\?|#|$)/i.test(videoUrl);
    const ytId = extractYouTubeId(videoUrl);

    const stopModalMedia = () => {
      if (videoPlayer) {
        videoPlayer.pause();
        videoPlayer.removeAttribute('src');
        videoPlayer.load();
        videoPlayer.hidden = true;
      }
      if (videoIframe) videoIframe.removeAttribute('src');
      if (videoEmbed) videoEmbed.hidden = true;
    };

    stopModalMedia();

    if (videoUrl && isLocalVideo) {
      if (videoPlayer) {
        videoPlayer.src = videoUrl;
        videoPlayer.hidden = false;
        videoPlayer.load();
      }
      if (videoWrap) videoWrap.hidden = false;
      if (videoLink) videoLink.hidden = true;
    } else if (ytId) {
      if (videoIframe) {
        videoIframe.src = `https://www.youtube.com/embed/${ytId}?rel=0`;
      }
      if (videoEmbed) videoEmbed.hidden = false;
      if (videoWrap) videoWrap.hidden = false;
      if (videoLink) {
        videoLink.href = videoUrl;
        videoLink.textContent = 'YouTube에서 보기 ↗';
        videoLink.hidden = false;
      }
    } else if (videoUrl) {
      if (videoWrap) videoWrap.hidden = true;
      if (videoLink) {
        videoLink.href = videoUrl;
        videoLink.textContent = '영상 링크 보기 ↗';
        videoLink.hidden = false;
      }
    } else {
      if (videoWrap) videoWrap.hidden = true;
      if (videoLink) videoLink.hidden = true;
    }

    dialog.scrollTop = 0;
    dialog.showModal();
  };

  // 모달 닫힐 때 재생 중인 로컬/YouTube 영상 정지
  const projectModalEl = document.getElementById('project-modal');
  if (projectModalEl) {
    projectModalEl.addEventListener('close', () => {
      const vp = document.getElementById('modal-video-player');
      if (vp) {
        vp.pause();
        vp.removeAttribute('src');
        vp.load();
      }
      const iframe = document.getElementById('modal-video-iframe');
      if (iframe) iframe.removeAttribute('src');
    });
  }

  // =========================================================================
  // 5. 문의 폼 검증(:user-invalid ARIA 동기화) 및 정적 전송
  // =========================================================================
  const setupAriaValidationSync = (form) => {
    const linkError = (el, shown) => {
      const errorId = el.dataset.error;
      if (!errorId) return;
      const ids = (el.getAttribute('aria-describedby') || '')
        .split(/\s+/)
        .filter((id) => id && id !== errorId);
      if (shown) ids.push(errorId);
      if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
      else el.removeAttribute('aria-describedby');
    };

    const supportsUserInvalid = CSS.supports('selector(:user-invalid)');
    const dirtyState = new WeakMap();

    const syncField = (el) => {
      if (!el.matches?.('input, select, textarea')) return;
      let isInvalid = false;

      if (supportsUserInvalid) {
        isInvalid = el.matches(':user-invalid');
      } else {
        const st = dirtyState.get(el);
        isInvalid = Boolean(st?.hasBlurred && !el.validity.valid);
        el.classList.toggle('user-invalid-fallback', isInvalid);
        el.classList.toggle('user-valid-fallback', Boolean(st?.hasBlurred && el.validity.valid));
      }

      el.setAttribute('aria-invalid', isInvalid ? 'true' : 'false');
      linkError(el, isInvalid);
    };

    form.querySelectorAll('input, select, textarea').forEach((el) => {
      el.setAttribute('aria-invalid', 'false');
    });

    form.addEventListener(
      'blur',
      (e) => {
        if (!supportsUserInvalid) {
          const st = dirtyState.get(e.target) || { hasInteracted: false, hasBlurred: false };
          st.hasBlurred = true;
          dirtyState.set(e.target, st);
        }
        syncField(e.target);
      },
      true
    );

    form.addEventListener('input', (e) => {
      if (!supportsUserInvalid) {
        const st = dirtyState.get(e.target) || { hasInteracted: false, hasBlurred: false };
        st.hasInteracted = true;
        dirtyState.set(e.target, st);
      }
      syncField(e.target);
    });

    form.addEventListener(
      'change',
      (e) => {
        if (!supportsUserInvalid) {
          const st = dirtyState.get(e.target) || { hasInteracted: true, hasBlurred: true };
          st.hasInteracted = true;
          st.hasBlurred = true;
          dirtyState.set(e.target, st);
        }
        syncField(e.target);
      },
      true
    );

    form.addEventListener(
      'invalid',
      (e) => {
        if (!supportsUserInvalid) {
          dirtyState.set(e.target, { hasInteracted: true, hasBlurred: true });
        }
        syncField(e.target);
      },
      true
    );

    form.addEventListener('reset', () => {
      setTimeout(() => {
        form.querySelectorAll('input, select, textarea').forEach((el) => {
          dirtyState.delete(el);
          el.classList.remove('user-invalid-fallback', 'user-valid-fallback');
          el.setAttribute('aria-invalid', 'false');
          linkError(el, false);
        });
      });
    });
  };

  const buildInquiryDraft = (form) => {
    const fd = new FormData(form);
    const lines = [
      `[인트로비전 프로젝트 의뢰서]`,
      ``,
      `담당자명: ${fd.get('name') || '-'}`,
      `회사/기관명: ${fd.get('organization') || '-'}`,
      `이메일: ${fd.get('email') || '-'}`,
      `연락처: ${fd.get('phone') || '-'}`,
      `프로젝트 분야: ${fd.get('projectType') || '-'}`,
      `예상 예산: ${fd.get('budget') || '협의 후 결정'}`,
      `희망 일정: ${fd.get('schedule') || '-'}`,
      `참고 포트폴리오: ${fd.get('referenceProject') || '-'}`,
      ``,
      `[프로젝트 상세 내용]`,
      `${fd.get('message') || ''}`,
    ];
    return {
      subject: `[프로젝트 의뢰] ${fd.get('organization') || fd.get('name')} — ${fd.get('projectType')}`,
      body: lines.join('\n'),
      data: Object.fromEntries(fd.entries()),
    };
  };

  const formatFileSize = (bytes) => {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1048576).toFixed(2)} MB`;
  };

  const setupInquiryForm = () => {
    const form = document.getElementById('inquiry-form');
    const statusEl = document.getElementById('form-status');
    const copyDraftBtn = document.getElementById('inq-copy-draft');
    const copyEmailBtn = document.getElementById('copy-email-btn');
    const fileInput = document.getElementById('inq-files');
    const fileDropzone = document.getElementById('file-dropzone');
    const fileSelectBtn = document.getElementById('file-select-btn');
    const fileList = document.getElementById('file-list');
    const fileSummary = document.getElementById('file-summary');
    if (!form) return;

    setupAriaValidationSync(form);

    // 다중 첨부파일 관리 (최대 10MB, 중복 제거, 드래그앤드롭)
    const attachedFiles = [];
    const getMaxBytes = () => (state.config?.inquiry?.maxAttachmentMB || 10) * 1024 * 1024;
    const getTotalBytes = () => attachedFiles.reduce((sum, f) => sum + f.size, 0);

    const setStatus = (tone, message) => {
      if (!statusEl) return;
      statusEl.hidden = false;
      statusEl.dataset.tone = tone;
      statusEl.textContent = message;
    };

    const renderFileList = () => {
      if (!fileList || !fileSummary) return;
      fileList.textContent = '';

      if (attachedFiles.length === 0) {
        fileList.hidden = true;
        fileSummary.hidden = true;
        return;
      }

      fileList.hidden = false;
      attachedFiles.forEach((file, idx) => {
        const li = document.createElement('li');
        li.className = 'file-item';

        const meta = document.createElement('div');
        meta.className = 'file-meta';
        const nameSpan = document.createElement('span');
        nameSpan.className = 'file-name';
        nameSpan.textContent = file.name;
        const sizeSpan = document.createElement('span');
        sizeSpan.className = 'file-size';
        sizeSpan.textContent = formatFileSize(file.size);
        meta.append(nameSpan, sizeSpan);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'file-remove-btn';
        removeBtn.setAttribute('aria-label', `${file.name} 첨부 삭제`);
        removeBtn.textContent = '삭제';
        removeBtn.addEventListener('click', () => {
          attachedFiles.splice(idx, 1);
          renderFileList();
          if (statusEl?.dataset.tone === 'error') statusEl.hidden = true;
        });

        li.append(meta, removeBtn);
        fileList.appendChild(li);
      });

      const maxMb = state.config?.inquiry?.maxAttachmentMB || 10;
      const total = getTotalBytes();
      fileSummary.hidden = false;
      fileSummary.className =
        total > getMaxBytes() ? 'file-summary mono file-summary--over' : 'file-summary mono';
      fileSummary.textContent = `첨부 ${attachedFiles.length}개 · 총 ${formatFileSize(total)} / ${maxMb} MB`;
    };

    const addFiles = (incoming) => {
      if (!incoming || incoming.length === 0) return;
      const maxMb = state.config?.inquiry?.maxAttachmentMB || 10;
      const maxBytes = getMaxBytes();
      const targetEmail =
        state.config?.inquiry?.fallbackEmail || state.config?.company?.email || 'procam@naver.com';
      let running = getTotalBytes();
      const candidates = [];

      for (const file of incoming) {
        const isDup = attachedFiles.some(
          (f) => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified
        );
        if (isDup) continue;
        if (running + file.size > maxBytes) {
          setStatus(
            'error',
            `첨부 파일 합계는 최대 ${maxMb}MB까지만 가능합니다. 대용량 파일은 ${targetEmail}로 직접 보내주세요.`
          );
          showToast(`첨부 파일 용량이 ${maxMb}MB를 초과했습니다.`);
          return;
        }
        running += file.size;
        candidates.push(file);
      }

      if (candidates.length > 0) {
        attachedFiles.push(...candidates);
        if (statusEl?.dataset.tone === 'error') statusEl.hidden = true;
        renderFileList();
      }
    };

    if (fileSelectBtn && fileInput) {
      fileSelectBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        fileInput.click();
      });
    }

    if (fileDropzone && fileInput) {
      fileDropzone.addEventListener('click', () => fileInput.click());

      ['dragenter', 'dragover'].forEach((evt) => {
        fileDropzone.addEventListener(evt, (e) => {
          e.preventDefault();
          e.stopPropagation();
          fileDropzone.classList.add('is-dragover');
        });
      });

      ['dragleave', 'dragend'].forEach((evt) => {
        fileDropzone.addEventListener(evt, (e) => {
          e.preventDefault();
          e.stopPropagation();
          if (!fileDropzone.contains(e.relatedTarget)) {
            fileDropzone.classList.remove('is-dragover');
          }
        });
      });

      fileDropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        e.stopPropagation();
        fileDropzone.classList.remove('is-dragover');
        if (e.dataTransfer?.files) addFiles(e.dataTransfer.files);
      });

      fileInput.addEventListener('change', () => {
        if (fileInput.files) addFiles(fileInput.files);
        fileInput.value = '';
      });
    }

    if (copyEmailBtn) {
      copyEmailBtn.addEventListener('click', () => {
        const email = state.config?.company?.email || 'procam@naver.com';
        copyText(email, `이메일(${email})이 복사되었습니다.`);
      });
    }

    if (copyDraftBtn) {
      copyDraftBtn.addEventListener('click', () => {
        const draft = buildInquiryDraft(form);
        copyText(`${draft.subject}\n\n${draft.body}`, '문의 내용이 클립보드에 복사되었습니다.');
      });
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();

      const honey = form.elements._honey ? form.elements._honey.value : '';
      if (honey) return;

      if (!form.checkValidity()) {
        const firstInvalid = form.querySelector(':invalid');
        firstInvalid?.focus();
        setStatus('error', '필수 항목(담당자명, 이메일, 프로젝트 분야, 상세 내용)을 확인해 주세요.');
        return;
      }

      const maxMb = state.config?.inquiry?.maxAttachmentMB || 10;
      const targetEmail =
        state.config?.inquiry?.fallbackEmail || state.config?.company?.email || 'procam@naver.com';
      const endpoint =
        state.config?.inquiry?.formEndpoint?.trim() || 'contact_mail.php';

      if (getTotalBytes() > getMaxBytes()) {
        setStatus(
          'error',
          `첨부 파일 합계가 ${maxMb}MB를 초과했습니다. 파일을 줄이거나 ${targetEmail}로 직접 보내주세요.`
        );
        return;
      }

      if (window.location.protocol === 'file:') {
        setStatus(
          'error',
          `로컬 파일(file://) 열기 상태에서는 웹 전송이 제한됩니다. PHP 호스팅 서버에 업로드하면 바로 전송되며, 지금은 ${targetEmail}로 직접 연락해 주세요.`
        );
        return;
      }

      const submitBtn = document.getElementById('inq-submit');
      submitBtn.disabled = true;
      submitBtn.textContent = '전송 중...';
      if (statusEl) statusEl.hidden = true;

      try {
        const formData = new FormData(form);
        formData.delete('attachment');
        formData.set('_honey', '');
        attachedFiles.forEach((file) => {
          formData.append('attachments[]', file, file.name);
        });

        const res = await fetch(endpoint, {
          method: 'POST',
          headers: { Accept: 'application/json' },
          body: formData,
        });

        const data = await res.json().catch(() => ({}));
        const serverMsg = String(data.message || '').trim();
        const isOk = res.ok && data.success === true;

        if (isOk) {
          form.reset();
          attachedFiles.length = 0;
          renderFileList();
          setStatus(
            'success',
            serverMsg || '문의가 접수되었습니다. 내용을 확인한 뒤 연락드리겠습니다.'
          );
          showToast('문의 내용을 담당자에게 보냈습니다.');
        } else {
          const detail = serverMsg || `서버 응답 오류 (HTTP ${res.status})`;
          setStatus(
            'error',
            `${detail} (문제가 계속되면 ${targetEmail}로 직접 메일을 보내주시거나 문의 내용을 복사해 주세요.)`
          );
        }
      } catch {
        setStatus(
          'error',
          `일시적인 네트워크 오류로 전송하지 못했습니다. ${targetEmail}로 직접 메일을 보내주시거나 아래 '문의 내용 복사' 버튼을 이용해 주세요.`
        );
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = '문의 보내기';
      }
    });
  };

  // =========================================================================
  // 6. 모바일 메뉴 및 검색
  // =========================================================================
  const setupNavigationAndSearch = () => {
    const toggle = document.getElementById('menu-toggle');
    const mobileNav = document.getElementById('mobile-nav');
    const header = document.getElementById('site-header');
    if (toggle && mobileNav) {
      const setMenuOpen = (open) => {
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? '메뉴 닫기' : '메뉴 열기');
        mobileNav.hidden = !open;
      };

      toggle.addEventListener('click', () => {
        const isOpen = toggle.getAttribute('aria-expanded') === 'true';
        setMenuOpen(!isOpen);
      });
      mobileNav.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => setMenuOpen(false));
      });
      document.addEventListener('click', (e) => {
        if (mobileNav.hidden) return;
        if (header && !header.contains(e.target)) {
          setMenuOpen(false);
        }
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !mobileNav.hidden) {
          setMenuOpen(false);
          toggle.focus();
        }
      });
    }

    const searchInput = document.getElementById('works-search');
    if (searchInput) {
      searchInput.addEventListener('input', (e) => {
        state.searchQuery = e.target.value;
        renderWorks();
      });
    }
  };

  // =========================================================================
  // 7. GSAP 애니메이션 (CDN 미로드 시에도 화면 표시 보장)
  // =========================================================================
  const initAnimations = () => {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced || typeof window.gsap === 'undefined') return;

    const gsap = window.gsap;
    if (window.ScrollTrigger) {
      gsap.registerPlugin(window.ScrollTrigger);
    }

    gsap.from('.reveal-hero', {
      y: 26,
      opacity: 0,
      duration: 0.85,
      stagger: 0.1,
      ease: 'power3.out',
      clearProps: 'transform,opacity',
    });

    if (window.ScrollTrigger) {
      gsap.utils.toArray('.reveal-up').forEach((el) => {
        gsap.from(el, {
          y: 24,
          opacity: 0,
          duration: 0.65,
          ease: 'power2.out',
          clearProps: 'transform,opacity',
          scrollTrigger: {
            trigger: el,
            start: 'top 88%',
            once: true,
          },
        });
      });
    }
  };

  // =========================================================================
  // 초기화
  // =========================================================================
  function setupFilm() {
    const stage = document.querySelector('.film-stage');
    if (!stage) return;
    const config = state.config.company || {};
    const cover = stage.querySelector('img');
    const background = stage.querySelector('video');
    const watch = document.querySelector('#watch');
    const dialog = document.querySelector('#reel');
    const player = dialog.querySelector('video');
    const slides = [cover];
    for (const id of new Set(config.heroProjects || [])) {
      const project = state.portfolio.find(p => p.id === id);
      if (!project?.thumbnail) continue;
      const image = new Image();
      image.src = project.thumbnail;
      image.alt = '';
      stage.insertBefore(image, background);
      slides.push(image);
    }
    let index = 0;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    let visible = true;
    let videoMode = false;
    let timer;

    function sync() {
      const run = !reduced.matches && visible && !document.hidden && !dialog.open;
      clearInterval(timer);
      if (run && videoMode) background.play().catch(() => {});
      else background.pause();
      if (run && !videoMode && slides.length > 1) {
        timer = setInterval(() => {
          slides[index].classList.remove('current');
          index = (index + 1) % slides.length;
          slides[index].classList.add('current');
        }, 6000);
      }
    }
    reduced.addEventListener('change', sync);
    document.addEventListener('visibilitychange', sync);
    new IntersectionObserver(([entry]) => {
      visible = entry.isIntersecting;
      sync();
    }).observe(stage);
    sync();
    if (!config.showreel) return;
    function setVideoMode(enabled) {
      videoMode = enabled;
      background.hidden = watch.hidden = !enabled;
      sync();
    }
    background.onloadeddata = () => setVideoMode(true);
    background.onerror = () => setVideoMode(false);
    background.muted = true;
    background.src = config.showreel;
    watch.onclick = () => {
      dialog.showModal();
      sync();
      player.src = config.showreel;
      player.play().catch(() => {});
    };
    dialog.onclose = () => { player.pause(); sync(); };
  }

  const init = async () => {
    const headerRow = document.querySelector('.header-inner');
    const darkSections = document.querySelectorAll('.hero, .section-dark, .site-footer');
    if (headerRow) {
      const updateHeader = () => {
        const midpoint = headerRow.offsetHeight / 2;
        const onDark = Array.from(darkSections).some(section => {
          const rect = section.getBoundingClientRect();
          return rect.top <= midpoint && rect.bottom > midpoint;
        });
        document.body.classList.toggle('header-on-dark', onDark);
      };
      window.addEventListener('scroll', updateHeader, { passive: true });
      window.addEventListener('resize', updateHeader);
      const observer = new ResizeObserver(updateHeader);
      darkSections.forEach(section => observer.observe(section));
      updateHeader();
    }
    setupNavigationAndSearch();
    setupInquiryForm();
    setupProjectModal();

    try {
      await loadData();
      renderCompanyInfo();
      setupFilm();
      renderCapabilities();
      renderProcess();
      renderClients();
      populateInquirySelects();
      renderFilterTabs();
      renderWorks();
      initAnimations();

      // 다른 페이지(videos.html, works.html)에서 #해시로 넘어온 경우 동적 렌더링 후 정확한 위치로 이동
      if (window.location.hash) {
        const hashTarget = document.getElementById(decodeURIComponent(window.location.hash.slice(1)));
        if (hashTarget) {
          requestAnimationFrame(() => {
            requestAnimationFrame(() => {
              hashTarget.scrollIntoView({ behavior: 'auto', block: 'start' });
            });
          });
        }
      }

      // works.html에서 넘어온 문의 참고 프로젝트 자동 입력
      const params = new URLSearchParams(window.location.search);
      const refParam = params.get('ref');
      const catParam = params.get('cat');
      const refInput = document.getElementById('inq-ref');
      if (refParam && refInput) refInput.value = refParam;
      const typeSelect = document.getElementById('inq-type');
      if (catParam && typeSelect) {
        const catMap = {
          'MAPPING & 360': '3D 프로젝션 매핑',
          INTERACTIVE: '인터랙티브·반응형 미디어',
          EXHIBITION: '전시관·홍보관 콘텐츠',
          'PR & FILM': '기업·관공서 홍보영상',
          '3D & CG': '3D 애니메이션·CG',
        };
        if (catMap[catParam]) typeSelect.value = catMap[catParam];
      }
    } catch (err) {
      console.error(err);
      const grid = document.getElementById('works-grid');
      if (grid) {
        grid.innerHTML =
          '<p class="works-empty">데이터를 불러오는 중 오류가 발생했습니다. 로컬 웹 서버 또는 관리자 도구로 실행해 주세요.</p>';
      }
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
