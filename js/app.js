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
    setText('hero-year', `${c.founded}—${currentYear}`);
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
    const endpoint = state.config?.inquiry?.formspreeEndpoint?.trim();
    const modeDesc = document.getElementById('inquiry-mode-desc');
    if (modeDesc) {
      if (endpoint) {
        modeDesc.textContent = '작성하신 의뢰서는 온라인 폼 서버를 통해 인트로비전 담당자에게 즉시 접수됩니다.';
      } else {
        modeDesc.textContent = `제출 시 작성하신 의뢰서가 기본 메일 앱(${c.email || 'procam@naver.com'})으로 자동 연결되며, 원클릭 복사도 가능합니다.`;
      }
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
        <span class="cap-no mono">${escapeHtml(item.no)}</span>
        <div class="cap-titles">
          <h3>${escapeHtml(item.titleEn)}</h3>
          <span>${escapeHtml(item.titleKo)}</span>
        </div>
        <p class="cap-desc">${escapeHtml(item.desc)}</p>
      </article>`
      )
      .join('');
  };

  const renderProcess = () => {
    const container = document.getElementById('process-grid');
    const items = state.config?.process;
    if (!container || !Array.isArray(items)) return;

    container.innerHTML = items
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

    container.innerHTML = clients.map((name) => `<li>${escapeHtml(name)}</li>`).join('');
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
    if (list.length === 0) {
      grid.innerHTML = '';
      empty.hidden = false;
      return;
    }

    empty.hidden = true;
    grid.innerHTML = list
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
          <span class="work-cta">VIEW CASE STUDY →</span>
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
        if (refInput) refInput.value = `${p.title} (${p.year})`;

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

    const videoLink = document.getElementById('modal-video-link');
    if (p.videoUrl) {
      videoLink.href = p.videoUrl;
      videoLink.hidden = false;
    } else {
      videoLink.hidden = true;
    }

    dialog.scrollTop = 0;
    dialog.showModal();
  };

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

  const setupInquiryForm = () => {
    const form = document.getElementById('inquiry-form');
    const statusEl = document.getElementById('form-status');
    const copyDraftBtn = document.getElementById('inq-copy-draft');
    const copyEmailBtn = document.getElementById('copy-email-btn');
    if (!form) return;

    setupAriaValidationSync(form);

    if (copyEmailBtn) {
      copyEmailBtn.addEventListener('click', () => {
        const email = state.config?.company?.email || 'procam@naver.com';
        copyText(email, `이메일(${email})이 복사되었습니다.`);
      });
    }

    if (copyDraftBtn) {
      copyDraftBtn.addEventListener('click', () => {
        const draft = buildInquiryDraft(form);
        copyText(`${draft.subject}\n\n${draft.body}`, '의뢰서 내용이 클립보드에 복사되었습니다.');
      });
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!form.checkValidity()) {
        const firstInvalid = form.querySelector(':invalid');
        firstInvalid?.focus();
        return;
      }

      const submitBtn = document.getElementById('inq-submit');
      const draft = buildInquiryDraft(form);
      const endpoint = state.config?.inquiry?.formspreeEndpoint?.trim();
      const targetEmail = state.config?.inquiry?.fallbackEmail || state.config?.company?.email || 'procam@naver.com';

      if (endpoint) {
        // 외부 폼 서비스(Formspree 등) AJAX 전송
        submitBtn.disabled = true;
        submitBtn.textContent = '전송 중...';
        try {
          const res = await fetch(endpoint, {
            method: 'POST',
            headers: {
              Accept: 'application/json',
              'Content-Type': 'application/json',
            },
            body: JSON.stringify(draft.data),
          });
          if (!res.ok) throw new Error('서버 응답 오류');

          statusEl.hidden = false;
          statusEl.dataset.tone = 'success';
          statusEl.textContent = '프로젝트 의뢰서가 정상적으로 접수되었습니다. 확인 후 빠르게 회신드리겠습니다.';
          form.reset();
        } catch {
          statusEl.hidden = false;
          statusEl.dataset.tone = 'error';
          statusEl.textContent = `온라인 전송에 실패했습니다. 아래 버튼으로 내용을 복사하거나 ${targetEmail}으로 직접 메일을 보내주세요.`;
        } finally {
          submitBtn.disabled = false;
          submitBtn.textContent = '의뢰서 전송하기';
        }
      } else {
        // 정적 웹 전용: mailto 실행 + 안내 메시지
        const mailtoUrl = `mailto:${encodeURIComponent(targetEmail)}?subject=${encodeURIComponent(
          draft.subject
        )}&body=${encodeURIComponent(draft.body)}`;

        statusEl.hidden = false;
        statusEl.dataset.tone = 'success';
        statusEl.textContent = `메일 앱이 실행됩니다(${targetEmail}). 메일 앱이 열리지 않는 경우 '의뢰서 내용 복사' 버튼으로 복사해 전송해 주세요.`;
        window.location.href = mailtoUrl;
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
  const init = async () => {
    setupNavigationAndSearch();
    setupInquiryForm();
    setupProjectModal();

    try {
      await loadData();
      renderCompanyInfo();
      renderCapabilities();
      renderProcess();
      renderClients();
      populateInquirySelects();
      renderFilterTabs();
      renderWorks();
      initAnimations();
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
