/**
 * Vídeos em loop das capas (video.ga-loop, logo depois da primeira imagem).
 * O vídeo só baixa e toca quando está na tela e a imagem antes dele é a que está à mostra
 * (o card e o palco trocam a classe is-active); fora disso, fica pausado.
 * Com "reduzir movimento" ou economia de dados, fica só a imagem.
 */

const allowed = () =>
  !window.matchMedia('(prefers-reduced-motion: reduce)').matches && !navigator.connection?.saveData;

export function watchLoop(video) {
  if (!video || !allowed()) return () => {};
  const img = video.previousElementSibling;
  let visible = false;

  const update = () => {
    const on = visible && !document.hidden && (!img || img.classList.contains('is-active'));
    if (on) {
      if (!video.src) video.src = video.dataset.loopSrc;
      video.play().catch(() => {});
    } else if (!video.paused) {
      video.pause();
    }
  };
  const onPlaying = () => video.classList.add('is-playing');

  const io = new IntersectionObserver(([entry]) => {
    visible = entry.isIntersecting;
    update();
  }, { rootMargin: '150px' });
  io.observe(video);
  const mo = img ? new MutationObserver(update) : null;
  mo?.observe(img, { attributes: true, attributeFilter: ['class'] });
  video.addEventListener('playing', onPlaying);
  document.addEventListener('visibilitychange', update);

  return () => {
    io.disconnect();
    mo?.disconnect();
    video.removeEventListener('playing', onPlaying);
    document.removeEventListener('visibilitychange', update);
    video.pause();
  };
}

export function initLoops(root) {
  const cleanups = [...root.querySelectorAll('video[data-loop-src]')].map(watchLoop);
  return () => cleanups.forEach((fn) => fn());
}
