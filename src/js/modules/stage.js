/**
 * "Monitor" estilo OBS: troca de cenas (dock), autoplay, timecode de REC,
 * inclinação 3D na tela de login e lightbox.
 */

import { __ } from '../lib/i18n';
import { readOrientation, saveOrientation } from '../lib/orientation';

const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function pad(n) {
  return String(n).padStart(2, '0');
}

/**
 * Arrastar para trocar de cena, com o dedo ou o mouse: as telas acompanham o gesto e, ao soltar, vem a vizinha
 * ou volta a mesma. A rolagem da página na vertical continua do navegador (touch-action: pan-y no CSS).
 * handle: o que se arrasta (seletor). width: largura de uma tela, se não for a do próprio handle. move(px, largura) desenha o gesto; drop(passo) termina: 1, -1 ou 0 (volta).
 */
function initSwipe(area, handle, { width: size, grab, move, drop }) {
  let start = null;
  let dx = 0;
  let dragged = false;

  const end = (e, cancelled = false) => {
    if (!start || e.pointerId !== start.id) return;
    const { width, time } = start;
    start = null;
    if (!dragged) return;
    const flick = Math.abs(dx) > 24 && Math.abs(dx) / (e.timeStamp - time) > 0.4;
    area.classList.remove('is-dragging');
    drop(!cancelled && (flick || Math.abs(dx) > width * 0.25) ? (dx < 0 ? 1 : -1) : 0);
  };

  area.classList.add('is-swipe');
  area.addEventListener('pointerdown', (e) => {
    const target = e.target.closest(handle);
    if (!start) dragged = false;
    if (start || !target || !e.isPrimary || e.button !== 0) return;
    start = { id: e.pointerId, x: e.clientX, time: e.timeStamp, width: size?.() || target.offsetWidth };
    dx = 0;
  });
  area.addEventListener('pointermove', (e) => {
    if (!start || e.pointerId !== start.id) return;
    dx = e.clientX - start.x;
    if (!dragged) {
      if (Math.abs(dx) < 8) return;
      dragged = true;
      area.setPointerCapture(e.pointerId);
      area.classList.add('is-dragging');
      grab?.();
    }
    move(Math.max(-start.width, Math.min(start.width, dx)), start.width);
  });
  area.addEventListener('pointerup', end);
  area.addEventListener('pointercancel', (e) => end(e, true));
  // Soltou fora antes de começar a arrastar (mouse).
  area.addEventListener('pointerleave', (e) => !dragged && end(e, true));
  // O clique que vem depois do arrasto não pode abrir a imagem ampliada.
  area.addEventListener(
    'click',
    (e) => {
      if (!dragged || e.detail === 0) return; // detail 0: tecla Enter
      dragged = false;
      e.preventDefault();
      e.stopPropagation();
    },
    true
  );
  area.addEventListener('dragstart', (e) => e.preventDefault());
}

function initStage(stage) {
  // Palco em pé (.stage-v): cada celular é um slide. Nos outros, o slide é a imagem do monitor.
  const phones = [...stage.querySelectorAll('.stage-v .phone')];
  const images = phones.length ? phones : [...stage.querySelectorAll('.monitor__screen img')];
  // Celular na frente do monitor: acompanha a cena horizontal pelo par de cada uma.
  const front = phones.length ? null : stage.querySelector('.phone');
  const frontImages = front ? [...front.querySelectorAll('img')] : [];
  const pairs = JSON.parse(stage.dataset.pairs || '[]');
  const tabs = [...stage.querySelectorAll('[data-scene]')];
  const label = stage.querySelector('[data-stage-label]');
  const timecode = stage.querySelector('[data-timecode]');
  const link = stage.querySelector('a.monitor__screen');
  const interval = Number(stage.dataset.stageInterval) || 3200;
  let autoplay = stage.dataset.stageAutoplay !== 'false' && images.length > 1 && !reduced;
  let index = 0;
  let timer = null;
  let visible = true;
  const timers = [];

  const show = (i) => {
    index = (i + images.length) % images.length;
    images.forEach((img, n) => img.classList.toggle('is-active', n === index));
    phones.forEach((phone, n) => {
      const d = (n - index + phones.length) % phones.length;
      phone.dataset.pos = d === 0 ? 'on' : d === 1 ? 'next' : d === phones.length - 1 ? 'prev' : 'off';
      phone.tabIndex = d === 0 ? 0 : -1;
    });
    frontImages.forEach((img, n) => img.classList.toggle('is-active', n === (pairs[index] || 0)));
    tabs.forEach((tab, n) => tab.setAttribute('aria-selected', String(n === index)));
    if (label) label.textContent = images[index]?.dataset.title || tabs[index]?.textContent || '';
    // Slider da home: cada tela é um template, então o link segue a tela visível.
    if (link && images[index]?.dataset.href) {
      link.href = images[index].dataset.href;
      link.setAttribute('aria-label', __('Ver o template %s', tabs[index]?.textContent || ''));
      if (front) front.href = link.href;
    }
    centerTab(tabs[index]);
  };

  // Rola só a faixa de abas, na horizontal. scrollIntoView também rolaria a página, e a troca
  // automática puxava a tela de quem estava lendo mais abaixo (visível no celular).
  const centerTab = (tab) => {
    const dock = tab?.parentElement;
    if (!dock || dock.scrollWidth <= dock.clientWidth) return;
    const t = tab.getBoundingClientRect();
    const d = dock.getBoundingClientRect();
    dock.scrollTo({ left: dock.scrollLeft + t.left - d.left - (d.width - t.width) / 2, behavior: reduced ? 'auto' : 'smooth' });
  };

  const tick = () => {
    if (autoplay && visible && !stage.matches(':hover')) show(index + 1);
  };

  if (autoplay) timer = setInterval(tick, interval);

  tabs.forEach((tab, n) =>
    tab.addEventListener('click', () => {
      autoplay = false;
      show(n);
    })
  );

  // Celular do lado: vem para o centro. O do centro abre a imagem ampliada (data-lightbox-src).
  phones.forEach((phone, n) =>
    phone.addEventListener('click', (e) => {
      if (n === index) return;
      e.stopPropagation();
      show(n);
    })
  );

  if (phones.length > 1) {
    const area = stage.querySelector('.stage-v');
    initSwipe(area, '.stage-v', {
      width: () => phones[0].offsetWidth,
      move: (px) => area.style.setProperty('--drag', `${px}px`),
      drop: (step) => {
        area.style.removeProperty('--drag');
        if (step) show(index + step);
      },
    });
  } else if (!link && images.length > 1) {
    // Monitor e celular da frente deslizam juntos, seja qual for o arrastado: --slide vai de -1 a 1 (uma tela).
    let near = [];
    let side = 0;
    let settle = null;
    const setSide = (value) => {
      if (value === side) return;
      side = value;
      near.forEach((img) => img.classList.remove('is-near'));
      const next = (index + side + images.length) % images.length;
      const pair = pairs[next] || 0;
      // Cenas diferentes podem ter o mesmo par vertical: aí o celular fica parado.
      const still = pair === (pairs[index] || 0);
      front?.classList.toggle('is-still', still);
      near = side ? [images[next], still ? null : frontImages[pair]].filter(Boolean) : [];
      near.forEach((img) => img.classList.add('is-near'));
      stage.style.setProperty('--side', side);
    };
    const finish = () => {
      if (!settle) return;
      const { step, timer: t } = settle;
      clearTimeout(t);
      settle = null;
      stage.classList.remove('is-settling');
      if (step) show(index + step);
      setSide(0);
      stage.style.removeProperty('--slide');
      void stage.offsetWidth; // aplica a troca sem animação antes de devolver as transições normais
      stage.classList.remove('is-sliding');
    };
    initSwipe(stage, '.monitor__screen, .phone', {
      grab: () => {
        finish();
        stage.classList.add('is-sliding');
      },
      move: (px, width) => {
        if (px) setSide(px < 0 ? 1 : -1);
        stage.style.setProperty('--slide', px / width);
      },
      drop: (step) => {
        stage.classList.add('is-settling');
        stage.style.setProperty('--slide', -step);
        settle = { step, timer: setTimeout(finish, reduced ? 0 : 320) };
      },
    });
  }

  // Setas do teclado na lista de cenas
  stage.querySelector('[role="tablist"]')?.addEventListener('keydown', (e) => {
    if (!['ArrowRight', 'ArrowLeft'].includes(e.key)) return;
    e.preventDefault();
    autoplay = false;
    show(index + (e.key === 'ArrowRight' ? 1 : -1));
    tabs[index]?.focus();
  });

  if (timecode) {
    const started = Date.now() - Math.floor(Math.random() * 3600) * 1000;
    const update = () => {
      const s = Math.floor((Date.now() - started) / 1000);
      timecode.textContent = `${pad(Math.floor(s / 3600))}:${pad(Math.floor(s / 60) % 60)}:${pad(s % 60)}`;
    };
    update();
    timers.push(setInterval(update, 1000));
  }

  const io = new IntersectionObserver(([entry]) => (visible = entry.isIntersecting));
  io.observe(stage);

  return () => {
    clearInterval(timer);
    timers.forEach(clearInterval);
    io.disconnect();
  };
}

/**
 * Página do template: botões As duas/Horizontal/Vertical trocam o palco e a grade de cenas de uma vez.
 * Abre na orientação escolhida por último, inclusive na listagem.
 */
function initOrientation(scope) {
  const buttons = [...scope.querySelectorAll('[data-orient-set]')];
  if (!buttons.length) return;
  const set = (value) => {
    scope.dataset.orient = value;
    buttons.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.orientSet === value)));
  };
  buttons.forEach((button) =>
    button.addEventListener('click', () => {
      const value = button.dataset.orientSet;
      const top = button.getBoundingClientRect().top;
      set(value);
      saveOrientation(value);
      // Cada palco tem os seus botões: o foco passa para o par que ficou à mostra, no mesmo ponto da tela.
      const twin = buttons.find((b) => b.dataset.orientSet === value && b.offsetParent && b.dataset.orientAt === button.dataset.orientAt);
      if (!twin) return;
      twin.focus({ preventScroll: true });
      window.scrollBy({ top: twin.getBoundingClientRect().top - top, behavior: 'instant' });
    })
  );
  set(readOrientation());
}

function openLightbox(src, alt = '') {
  const box = document.createElement('div');
  box.className = 'lightbox';
  box.setAttribute('role', 'dialog');
  box.setAttribute('aria-modal', 'true');
  box.setAttribute('aria-label', __('Imagem ampliada'));
  box.innerHTML = `<button type="button" class="icon-btn absolute right-4 top-4 bg-ink-900" aria-label="${__('Fechar')}">
      <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
    </button>`;
  const img = document.createElement('img');
  img.src = src;
  img.alt = alt;
  box.append(img);

  const previous = document.activeElement;
  const close = () => {
    box.remove();
    document.removeEventListener('keydown', onKey);
    previous?.focus?.();
  };
  const onKey = (e) => e.key === 'Escape' && close();
  box.addEventListener('click', close);
  document.addEventListener('keydown', onKey);
  document.body.append(box);
  box.querySelector('button').focus();
}

function initTilt(visual) {
  const tilt = visual.querySelector('[data-auth-tilt]');
  if (!tilt || reduced || !window.matchMedia('(pointer: fine)').matches) return () => {};
  const onMove = (e) => {
    const r = visual.getBoundingClientRect();
    const x = (e.clientX - r.left) / r.width - 0.5;
    const y = (e.clientY - r.top) / r.height - 0.5;
    tilt.style.transform = `rotateY(${-14 + x * 16}deg) rotateX(${6 - y * 10}deg) rotateZ(1deg)`;
  };
  const onLeave = () => (tilt.style.transform = '');
  visual.addEventListener('pointermove', onMove);
  visual.addEventListener('pointerleave', onLeave);
  return () => {
    visual.removeEventListener('pointermove', onMove);
    visual.removeEventListener('pointerleave', onLeave);
  };
}

export function initStages(root = document) {
  const cleanups = [...root.querySelectorAll('[data-stage]')].map(initStage);
  root.querySelectorAll('[data-orient]').forEach(initOrientation);
  root.querySelectorAll('[data-auth-visual]').forEach((v) => cleanups.push(initTilt(v)));

  const onClick = (e) => {
    const single = e.target.closest('[data-lightbox-src]');
    if (single) {
      openLightbox(single.dataset.lightboxSrc, single.getAttribute('aria-label') || '');
      return;
    }
    const screen = e.target.closest('[data-lightbox]');
    if (screen) {
      const img = screen.querySelector('img.is-active') || screen.querySelector('img');
      if (img) openLightbox(img.src, img.alt);
    }
  };
  root.addEventListener('click', onClick);
  cleanups.push(() => root.removeEventListener('click', onClick));

  return () => cleanups.forEach((fn) => fn && fn());
}
