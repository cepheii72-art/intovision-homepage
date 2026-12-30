/**
 * INTROVISION Videos 전용 페이지 스크립트
 * - data/videos.json 로드, 카테고리 필터, 검색, 로컬 MP4 & YouTube 임베드 재생
 */
(() => {
  const state = {
    videos: [],
    category: 'ALL',
    query: '',
    currentVideo: null,
  };

  const esc = (s) => String(s ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  const extractYouTubeId = (url) => {
    if (!url) return '';
    const m = url.match(/(?:youtube\.com\/(?:watch\?.*?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i);
    return m ? m[1] : '';
  };

  const isLocalVideo = (url) => /\.(mp4|webm|mov|m4v)(\?|#|$)/i.test(url || '');

  const getThumbUrl = (item) => {
    if (item.thumbnail) return item.thumbnail;
    const ytId = extractYouTubeId(item.videoUrl);
    if (ytId) return `https://img.youtube.com/vi/${ytId}/hqdefault.jpg`;
    return '';
  };

  const setupMobileMenu = () => {
    const toggle = document.getElementById('menu-toggle');
    const drawer = document.getElementById('mobile-nav');
    if (!toggle || !drawer) return;
    toggle.addEventListener('click', () => {
      const open = drawer.hidden;
      drawer.hidden = !open;
      toggle.setAttribute('aria-expanded', String(open));
    });
    drawer.querySelectorAll('a').forEach((a) => {
      a.addEventListener('click', () => {
        drawer.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
      });
    });
  };

  const renderTabs = () => {
    const wrap = document.getElementById('videos-filter-tabs');
    if (!wrap) return;
    const cats = ['ALL', ...new Set(state.videos.map((v) => (v.category || '').trim()).filter(Boolean))];
    if (cats.length <= 1) {
      wrap.innerHTML = '';
      return;
    }
    wrap.innerHTML = cats
      .map(
        (c) => `<button type="button" class="filter-btn" role="tab" data-cat="${esc(c)}" aria-selected="${String(c === state.category)}">${esc(c)}</button>`
      )
      .join('');
    wrap.querySelectorAll('.filter-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.category = btn.dataset.cat;
        renderTabs();
        renderGrid();
      });
    });
  };

  const getFiltered = () => {
    const q = state.query.trim().toLowerCase();
    return state.videos.filter((v) => {
      const matchCat = state.category === 'ALL' || v.category === state.category;
      const matchQ = !q || `${v.title || ''} ${v.desc || ''} ${v.category || ''} ${v.year || ''}`.toLowerCase().includes(q);
      return matchCat && matchQ;
    });
  };

  const renderGrid = () => {
    const grid = document.getElementById('videos-grid');
    const empty = document.getElementById('videos-empty');
    if (!grid || !empty) return;
    const list = getFiltered();
    if (!list.length) {
      grid.innerHTML = '';
      empty.hidden = false;
      return;
    }
    empty.hidden = true;
    grid.innerHTML = list
      .map((item) => {
        const thumb = getThumbUrl(item);
        const isYt = Boolean(extractYouTubeId(item.videoUrl));
        const media = thumb
          ? `<img src="${esc(thumb)}" alt="${esc(item.title)}" loading="lazy">`
          : `<div class="video-thumb-placeholder"><span>${isYt ? 'YOUTUBE' : 'VIDEO'}</span></div>`;
        return `
        <button type="button" class="video-card" data-id="${esc(item.id)}">
          <div class="video-thumb">
            ${media}
            <span class="video-play-icon" aria-hidden="true">▶</span>
            ${item.category ? `<span class="work-badge">${esc(item.category)}</span>` : ''}
          </div>
          <div class="work-body">
            <div class="work-meta mono">
              <span>${isYt ? 'YouTube' : 'Video'}</span>
              <span>${esc(item.year || '')}</span>
            </div>
            <h3 class="work-title">${esc(item.title)}</h3>
            ${item.desc ? `<p class="work-subtitle">${esc(item.desc)}</p>` : ''}
          </div>
        </button>`;
      })
      .join('');
  };

  const setupModal = () => {
    const dialog = document.getElementById('video-modal');
    const grid = document.getElementById('videos-grid');
    const vidEl = document.getElementById('vmodal-video');
    const ytWrap = document.getElementById('vmodal-yt-wrap');
    const iframe = document.getElementById('vmodal-iframe');
    const extLink = document.getElementById('vmodal-ext-link');
    const inquireBtn = document.getElementById('vmodal-inquire-btn');
    if (!dialog || !grid) return;

    if (inquireBtn) {
      inquireBtn.addEventListener('click', () => {
        const item = state.currentVideo;
        dialog.close();
        if (!item) {
          window.location.href = 'index.html#contact';
          return;
        }
        const qs = new URLSearchParams({ ref: item.title + (item.year ? ` (${item.year})` : '') });
        if (item.category) qs.set('cat', item.category);
        window.location.href = `index.html?${qs.toString()}#contact`;
      });
    }

    const stopMedia = () => {
      if (vidEl) {
        vidEl.pause();
        vidEl.removeAttribute('src');
        vidEl.load();
        vidEl.hidden = true;
      }
      if (iframe) iframe.removeAttribute('src');
      if (ytWrap) ytWrap.hidden = true;
    };

    dialog.addEventListener('close', () => {
      stopMedia();
      dialog.returnValue = '';
    });

    if (!('closedBy' in HTMLDialogElement.prototype)) {
      let outsideDown = false;
      const isOut = (e) => {
        const r = dialog.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      dialog.addEventListener('pointerdown', (e) => { outsideDown = isOut(e); });
      dialog.addEventListener('pointerup', (e) => { if (outsideDown && isOut(e)) dialog.close(); });
    }

    grid.addEventListener('click', (e) => {
      const card = e.target.closest('.video-card');
      if (!card) return;
      const item = state.videos.find((v) => v.id === card.dataset.id);
      if (!item) return;
      state.currentVideo = item;

      stopMedia();
      const url = (item.videoUrl || '').trim();
      const ytId = extractYouTubeId(url);

      document.getElementById('vmodal-meta').textContent = `${item.category || 'VIDEO'}${item.year ? ' · ' + item.year : ''}`;
      document.getElementById('vmodal-title').textContent = item.title || '';
      document.getElementById('vmodal-desc').textContent = item.desc || '';

      if (ytId) {
        iframe.src = `https://www.youtube.com/embed/${ytId}?rel=0`;
        ytWrap.hidden = false;
        extLink.href = url;
        extLink.textContent = 'YouTube에서 보기 ↗';
        extLink.hidden = false;
      } else if (url && isLocalVideo(url)) {
        vidEl.src = url;
        vidEl.hidden = false;
        vidEl.load();
        extLink.hidden = true;
      } else if (url) {
        extLink.href = url;
        extLink.textContent = '영상 링크 보기 ↗';
        extLink.hidden = false;
      } else {
        extLink.hidden = true;
      }

      dialog.scrollTop = 0;
      dialog.showModal();
    });
  };

  const init = async () => {
    setupMobileMenu();
    setupModal();
    const yearEl = document.getElementById('footer-year');
    if (yearEl) yearEl.textContent = String(new Date().getFullYear());

    const searchInput = document.getElementById('videos-search');
    if (searchInput) {
      searchInput.addEventListener('input', (e) => {
        state.query = e.target.value || '';
        renderGrid();
      });
    }

    try {
      const res = await fetch(`data/videos.json?t=${Date.now()}`);
      const data = await res.json();
      state.videos = Array.isArray(data) ? data.sort((a, b) => (a.order || 999) - (b.order || 999)) : [];
      renderTabs();
      renderGrid();
    } catch (err) {
      console.error(err);
      renderGrid();
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
