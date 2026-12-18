/**
 * Google Identity Services (popup de token), usado no login (AuthApp) e em Minha conta › Perfil.
 *
 * O script é carregado assim que a tela abre e o cliente fica pronto antes do clique: navegadores
 * bloqueiam popups abertos depois de esperas assíncronas.
 */

import { __ } from './i18n';

let gisPromise = null;

export function loadGis() {
  if (window.google?.accounts?.oauth2) return Promise.resolve();
  gisPromise ??= new Promise((resolve, reject) => {
    const s = document.createElement('script');
    s.src = 'https://accounts.google.com/gsi/client';
    s.async = true;
    s.onload = resolve;
    s.onerror = () => {
      gisPromise = null;
      reject(new Error(__('Não foi possível carregar o login do Google.')));
    };
    document.head.append(s);
  });
  return gisPromise;
}

/**
 * Cliente pronto para abrir o popup: chame .requestAccessToken() direto no clique.
 * onError recebe a mensagem, ou null quando a pessoa só fechou o popup.
 */
export async function googleTokenClient(clientId, { onToken, onError }) {
  await loadGis();
  return window.google.accounts.oauth2.initTokenClient({
    client_id: clientId,
    scope: 'openid email profile',
    callback: (res) => {
      if (res.error) onError(res.error_description || __('Login com Google cancelado.'));
      else onToken(res.access_token);
    },
    error_callback: (err) => onError(err?.type !== 'popup_closed' ? __('Não foi possível abrir o login do Google.') : null),
  });
}
