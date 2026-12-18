/**
 * Vídeos em loop das capas (video.ga-loop, logo depois da primeira imagem).
 * O vídeo só baixa e toca quando está na tela e a imagem antes dele é a que está à mostra
 * (o card e o palco trocam a classe is-active); fora disso, fica pausado.
 * Com "reduzir movimento" ou economia de dados, fica só a imagem.
 * A imagem é o primeiro quadro do vídeo (gerada junto pelo _kit/loop.js): o vídeo entra sem fade e,
 * depois de sumir, volta ao quadro 0 para a próxima troca também ser invisível.
 */

const allowed = () =>
  !window.matchMedia('(prefers-reduced-motion: reduce)').matches && !navigator.connection?.saveData;

export function watchLoop(video) {
  if (!video || !allowed()) return () => {};
  const img = video.previousElementSibling;
  let visible = false;
  let rewind = 0;
  let wait = 0;
  let readyAt = 0; // quando a imagem acaba de virar a ativa, o vídeo espera ela terminar de entrar
  let wasActive = !img || img.classList.contains('is-active');

  const update = () => {
    const on = visible && !document.hidden && (!img || img.classList.contains('is-active'));
    if (on && performance.now() < readyAt) {
      clearTimeout(wait);
      wait = setTimeout(update, readyAt - performance.now());
      return;
    }
    if (on) {
      clearTimeout(rewind);
      if (!video.src) video.src = video.dataset.loopSrc;
      video.play().catch(() => {});
    } else if (!video.paused) {
      video.pause();
      // espera o fade de saída (700ms no CSS) e volta ao começo, escondido
      clearTimeout(rewind);
      rewind = setTimeout(() => {
        video.classList.remove('is-playing');
        video.currentTime = 0;
      }, 800);
    }
  };
  const onPlaying = () => video.classList.add('is-playing');

  const io = new IntersectionObserver(([entry]) => {
    visible = entry.isIntersecting;
    update();
  }, { rootMargin: '150px' });
  io.observe(video);
  const mo = img
    ? new MutationObserver(() => {
        const active = img.classList.contains('is-active');
        if (active && !wasActive) readyAt = performance.now() + 750; // fade/zoom da imagem: 700ms
        wasActive = active;
        update();
      })
    : null;
  mo?.observe(img, { attributes: true, attributeFilter: ['class'] });
  video.addEventListener('playing', onPlaying);
  document.addEventListener('visibilitychange', update);

  return () => {
    clearTimeout(rewind);
    clearTimeout(wait);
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
