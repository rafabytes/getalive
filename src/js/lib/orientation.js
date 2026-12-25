/**
 * Orientação preferida para ver os templates, lembrada neste navegador:
 * 'both' (monitor com o celular na frente), 'h' (só horizontal) ou 'v' (só vertical).
 */

const KEY = 'ga-orientation';

export function readOrientation() {
  try {
    const value = localStorage.getItem(KEY);
    return ['both', 'h', 'v'].includes(value) ? value : 'both';
  } catch {
    return 'both';
  }
}

export function saveOrientation(value) {
  try {
    localStorage.setItem(KEY, value);
  } catch {
    // Sem armazenamento (navegação privada): vale só nesta página.
  }
}
