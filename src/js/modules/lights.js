/**
 * Luzes de fundo do topo da home ([data-lights]): acompanham o mouse bem devagar e voltam ao lugar quando ele sai.
 * data-light é o quanto cada luz se aproxima do cursor (1 = vai até ele).
 * O aumento da luz no hover das telas fica no CSS (.hero-light). Sem mouse ou com "reduzir movimento", ficam paradas.
 */

const EASE = 1.6; // por segundo: quanto menor, mais lenta

export function initLights(root = document) {
  if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    return () => {};
  }
  const cleanups = [...root.querySelectorAll('[data-lights]')].map((area) => {
    const lights = [...area.querySelectorAll('[data-light]')].map((el) => ({ el, follow: Number(el.dataset.light), x: 0, y: 0, tx: 0, ty: 0 }));
    let frame = 0;
    let last = 0;

    const tick = (now) => {
      // Pelo tempo, e não por quadro: mesma velocidade em telas de 60 e de 144 Hz.
      const k = 1 - Math.exp((-EASE * Math.min(now - last, 50)) / 1000);
      last = now;
      let moving = false;
      lights.forEach((l) => {
        l.x += (l.tx - l.x) * k;
        l.y += (l.ty - l.y) * k;
        if (Math.abs(l.tx - l.x) + Math.abs(l.ty - l.y) > 0.3) moving = true;
        l.el.style.translate = `${l.x.toFixed(1)}px ${l.y.toFixed(1)}px`;
      });
      frame = moving ? requestAnimationFrame(tick) : 0;
    };
    const start = () => {
      if (frame) return;
      last = performance.now();
      frame = requestAnimationFrame(tick);
    };
    const move = (e) => {
      const r = area.getBoundingClientRect();
      lights.forEach((l) => {
        // offset* ignora translate/scale: é sempre o centro da luz parada.
        l.tx = (e.clientX - r.left - l.el.offsetLeft - l.el.offsetWidth / 2) * l.follow;
        l.ty = (e.clientY - r.top - l.el.offsetTop - l.el.offsetHeight / 2) * l.follow;
      });
      start();
    };
    const rest = () => {
      lights.forEach((l) => {
        l.tx = 0;
        l.ty = 0;
      });
      start();
    };
    area.addEventListener('pointermove', move);
    area.addEventListener('pointerleave', rest);
    return () => {
      cancelAnimationFrame(frame);
      area.removeEventListener('pointermove', move);
      area.removeEventListener('pointerleave', rest);
    };
  });
  return () => cleanups.forEach((fn) => fn());
}
