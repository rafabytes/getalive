/**
 * Formulários da conta: perfil e exclusão.
 */

import { api } from '../lib/api';
import { googleTokenClient } from '../lib/google';
import { toast } from './toast';
import { __ } from '../lib/i18n';

function setStatus(form, message, ok) {
  const el = form.querySelector('[data-form-status]');
  if (!el) return;
  el.textContent = message;
  el.className = `text-sm ${ok ? 'text-lime' : 'text-live'}`;
}

function setFieldError(form, field) {
  form.querySelectorAll('.field').forEach((f) => f.classList.remove('has-error'));
  if (field) form.elements[field]?.closest('.field')?.classList.add('has-error');
  if (field) form.elements[field]?.focus();
}

const handlers = {
  async profile(form) {
    const data = Object.fromEntries(new FormData(form));
    const res = await api('account/profile', data);
    form.querySelectorAll('input[type="password"]').forEach((i) => (i.value = ''));
    document.querySelectorAll('[data-user-menu-toggle] .truncate').forEach((el) => (el.textContent = res.name.split(' ')[0]));
    // Senha trocada = sessão nova: o link de sair precisa do nonce novo.
    if (res.logout) document.querySelectorAll('a[href*="action=logout"]').forEach((a) => (a.href = res.logout));
    toast(res.message);
    return res.message;
  },
  async delete(form) {
    const res = await api('account/delete', Object.fromEntries(new FormData(form)));
    window.location.href = res.redirect;
    return __('Conta excluída. Até logo!');
  },
};

/*
 * Contas conectadas (Perfil): conectar o Google (popup), desconectar Google ou Twitch.
 * A Twitch conecta por um link comum (vai e volta com ?twitch=): aqui só limpamos a URL.
 */
function initConnections(root) {
  const box = root.querySelector('[data-connections]');
  if (!box) return () => {};

  const url = new URL(window.location.href);
  if (url.searchParams.has('twitch') || url.searchParams.has('twitch_erro')) {
    url.searchParams.delete('twitch');
    url.searchParams.delete('twitch_erro');
    window.history.replaceState(window.history.state, '', url);
  }

  const run = async (button, call) => {
    button.disabled = true;
    try {
      const res = await call();
      toast(res.message);
      setTimeout(() => window.location.reload(), 700);
    } catch (err) {
      toast(err.message, 'alert');
      button.disabled = false;
    }
  };

  // Google: o cliente fica pronto antes do clique, para o popup não ser bloqueado.
  const googleButton = box.querySelector('[data-google-link]');
  let google = null;
  if (googleButton && window.GA?.googleClientId) {
    googleButton.disabled = true;
    googleTokenClient(window.GA.googleClientId, {
      onToken: (token) => run(googleButton, () => api('account/google-link', { access_token: token })),
      onError: (text) => {
        googleButton.disabled = false;
        if (text) toast(text, 'alert');
      },
    })
      .then((client) => {
        google = client;
        googleButton.disabled = false;
      })
      .catch((err) => toast(err.message, 'alert'));
  }

  const onClick = (e) => {
    const unlink = e.target.closest('[data-unlink]');
    if (unlink) run(unlink, () => api('account/unlink', { provider: unlink.dataset.unlink }));
    if (e.target.closest('[data-google-link]') && google) {
      googleButton.disabled = true;
      google.requestAccessToken();
    }
  };
  box.addEventListener('click', onClick);
  return () => box.removeEventListener('click', onClick);
}

export function initAccount(root = document) {
  const stopConnections = initConnections(root);
  const forms = [...root.querySelectorAll('[data-account-form]')];
  const onSubmit = async (e) => {
    const form = e.currentTarget;
    e.preventDefault();
    const button = form.querySelector('[type="submit"]');
    button.disabled = true;
    setFieldError(form, null);
    try {
      setStatus(form, await handlers[form.dataset.accountForm](form), true);
    } catch (err) {
      setStatus(form, err.message, false);
      setFieldError(form, err.field);
    } finally {
      button.disabled = false;
    }
  };
  forms.forEach((form) => form.addEventListener('submit', onSubmit));
  return () => {
    stopConnections();
    forms.forEach((form) => form.removeEventListener('submit', onSubmit));
  };
}
