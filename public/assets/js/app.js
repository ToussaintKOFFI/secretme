document.addEventListener('DOMContentLoaded', () => {
  const dismissibleMenuSelector = 'details.mobile-create-menu, details.notification-menu, details.chat-thread-menu, details.chat-conversation-menu, details.chat-message-actions, details.chat-reaction-picker, details.report-details, details[data-dismiss-outside]';
  document.addEventListener('pointerdown', (event) => {
    document.querySelectorAll(`${dismissibleMenuSelector}[open]`).forEach((menu) => {
      if (!menu.contains(event.target)) menu.open = false;
    });
  }, true);
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const openMenus = [...document.querySelectorAll(`${dismissibleMenuSelector}[open]`)];
    const menu = openMenus.at(-1);
    if (!menu) return;
    menu.open = false;
    menu.querySelector(':scope > summary')?.focus();
  });

  document.querySelectorAll('[data-toast-close]').forEach((button) => button.addEventListener('click', () => button.closest('[data-toast]')?.remove()));
  document.querySelectorAll('[data-toast]').forEach((toast) => setTimeout(() => toast.remove(), 6500));

  document.querySelectorAll('[data-copy], [data-copy-value]').forEach((button) => {
    button.addEventListener('click', async () => {
      const target = button.dataset.copy ? document.getElementById(button.dataset.copy) : button;
      const value = button.dataset.copyValue || target?.dataset.copyValue || target?.textContent?.trim() || '';
      if (!value) return;
      try {
        await navigator.clipboard.writeText(value);
        const original = button.textContent;
        button.dataset.originalLabel = original;
        button.textContent = 'Lien copié';
        setTimeout(() => { button.textContent = button.dataset.originalLabel || original; }, 1800);
      } catch {
        const temporary = document.createElement('textarea');
        temporary.value = value; temporary.setAttribute('readonly', '');
        temporary.style.position = 'fixed'; temporary.style.opacity = '0';
        document.body.append(temporary); temporary.select(); document.execCommand('copy'); temporary.remove();
        button.textContent = 'Lien copié';
        setTimeout(() => { button.textContent = button.dataset.originalLabel || 'Copier le lien'; }, 1800);
      }
    });
  });

  document.querySelectorAll('[data-count]').forEach((counter) => {
    const textarea = document.getElementById(counter.dataset.count);
    if (!textarea) return;
    const update = () => { counter.textContent = String(textarea.value.length); };
    textarea.addEventListener('input', update); update();
  });

  const avQuestionForm = document.querySelector('.av-question-form');
  if (avQuestionForm) {
    const category = avQuestionForm.querySelector('[name="categorie"]');
    const type = avQuestionForm.querySelector('[name="type_prompt"]');
    const content = avQuestionForm.querySelector('[name="contenu"]');
    const previewCategory = avQuestionForm.querySelector('[data-av-preview-category]');
    const previewType = avQuestionForm.querySelector('[data-av-preview-type]');
    const previewContent = avQuestionForm.querySelector('[data-av-preview-content]');
    const categoryLabels = { couple: 'Couple', amitie: 'Amitié', mixte: 'Mixte' };
    const typeLabels = { action: 'Action', verite: 'Vérité' };
    const updateQuestionPreview = () => {
      if (previewCategory) previewCategory.textContent = categoryLabels[category?.value] || 'Catégorie';
      if (previewType && type) {
        previewType.textContent = typeLabels[type.value] || 'Type';
        previewType.className = `av-type-tag av-type-${type.value}`;
      }
      if (previewContent && content) previewContent.textContent = content.value.trim() || 'Le contenu apparaîtra ici.';
    };
    category?.addEventListener('change', updateQuestionPreview);
    type?.addEventListener('change', updateQuestionPreview);
    content?.addEventListener('input', updateQuestionPreview);
    updateQuestionPreview();
  }

  const signToggle = document.querySelector('[data-sign-toggle]');
  if (signToggle) signToggle.addEventListener('change', () => {
    const state = document.querySelector('[data-sign-state]');
    const signature = document.querySelector('[name="signature"]');
    if (state) state.value = signToggle.checked ? '1' : '0';
    if (signature) signature.required = signToggle.checked;
  });

  const confirmDialog = document.querySelector('[data-confirm-dialog]');
  if (confirmDialog) {
    const confirmMessage = confirmDialog.querySelector('[data-confirm-message]');
    const confirmButton = confirmDialog.querySelector('[data-confirm-submit]');
    let pendingForm = null;
    let pendingSubmitter = null;

    document.querySelectorAll('form[data-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
      if (form.dataset.confirmApproved === 'true') {
        delete form.dataset.confirmApproved;
        return;
      }
      if (typeof confirmDialog.showModal !== 'function') {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        return;
      }
      event.preventDefault();
      pendingForm = form;
      pendingSubmitter = event.submitter || null;
      if (confirmMessage) confirmMessage.textContent = form.dataset.confirm || 'Confirme cette action pour continuer.';
      if (!confirmDialog.open) confirmDialog.showModal();
    }));

    confirmDialog.querySelector('[data-confirm-cancel]')?.addEventListener('click', () => confirmDialog.close());
    confirmButton?.addEventListener('click', () => {
      if (!pendingForm) {
        confirmDialog.close();
        return;
      }
      const form = pendingForm;
      const submitter = pendingSubmitter;
      pendingForm = null;
      pendingSubmitter = null;
      form.dataset.confirmApproved = 'true';
      confirmDialog.close();
      if (submitter?.form === form) form.requestSubmit(submitter);
      else form.requestSubmit();
    });
    confirmDialog.addEventListener('close', () => {
      pendingForm = null;
      pendingSubmitter = null;
    });
    confirmDialog.addEventListener('click', (event) => {
      if (event.target === confirmDialog) confirmDialog.close();
    });
  }

  document.querySelectorAll('[data-event-form]').forEach((form) => {
    const type = form.querySelector('[data-event-type]');
    const datedFields = form.querySelector('[data-event-date]');
    const birthdayFields = form.querySelector('[data-birthday-date]');
    if (!type || !datedFields || !birthdayFields) return;
    const syncFields = () => {
      const isBirthday = type.value === 'anniversaire';
      datedFields.hidden = isBirthday;
      birthdayFields.hidden = !isBirthday;
      datedFields.querySelectorAll('input').forEach((input) => { input.required = !isBirthday && input.type === 'date'; });
      birthdayFields.querySelectorAll('input, select').forEach((input) => { input.required = isBirthday; });
    };
    type.addEventListener('change', syncFields);
    syncFields();
  });

  document.querySelectorAll('.truth-choice input[type="radio"]').forEach((input) => input.addEventListener('change', () => {
    document.querySelectorAll('.truth-choice').forEach((label) => label.classList.toggle('is-selected', label.contains(input) && input.checked));
  }));

  const appBase = document.body.dataset.appBase || '';
  const soundToggle = document.querySelector('[data-sound-preference]');
  const soundIsEnabled = () => document.body.dataset.notificationSound !== '0' && (!soundToggle || soundToggle.checked);
  let audioContext = null;
  const unlockAudio = async () => {
    if (!soundIsEnabled() || !('AudioContext' in window || 'webkitAudioContext' in window)) return;
    const Context = window.AudioContext || window.webkitAudioContext;
    if (!audioContext) audioContext = new Context();
    if (audioContext.state === 'suspended') await audioContext.resume().catch(() => {});
  };
  const playChime = () => {
    if (!soundIsEnabled() || !audioContext || audioContext.state !== 'running') return;
    const now = audioContext.currentTime;
    [880, 1174].forEach((frequency, index) => {
      const oscillator = audioContext.createOscillator();
      const gain = audioContext.createGain();
      const start = now + index * 0.13;
      oscillator.type = 'sine';
      oscillator.frequency.setValueAtTime(frequency, start);
      gain.gain.setValueAtTime(0.0001, start);
      gain.gain.exponentialRampToValueAtTime(0.11, start + 0.025);
      gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.34);
      oscillator.connect(gain); gain.connect(audioContext.destination);
      oscillator.start(start); oscillator.stop(start + 0.36);
    });
  };
  document.addEventListener('pointerdown', () => { unlockAudio().catch(() => {}); }, { once: true, passive: true });

  const showLiveToast = (title, url = '') => {
    const main = document.getElementById('main');
    if (!main) return;
    const toast = document.createElement('div');
    toast.className = 'toast toast-success'; toast.setAttribute('role', 'status');
    const message = title || 'Une nouvelle notification t’attend.';
    const text = document.createElement(url ? 'a' : 'span'); text.textContent = message;
    if (url) { text.href = url.startsWith('http') || url.startsWith('/') ? url : `${appBase}/index.php${url.startsWith('?') ? url : `?r=${encodeURIComponent(url)}`}`; text.className = 'toast-link'; }
    const close = document.createElement('button'); close.type = 'button'; close.setAttribute('aria-label', 'Fermer'); close.textContent = '×';
    close.addEventListener('click', () => toast.remove()); toast.append(text, close); main.prepend(toast);
    setTimeout(() => toast.remove(), 6500);
  };
  let liveInboxReloadScheduled = false;
  const refreshInboxForSecret = () => {
    const editing = document.activeElement?.matches('input, textarea, select, [contenteditable="true"]');
    if (liveInboxReloadScheduled || document.body.dataset.route !== 'inbox' || document.visibilityState !== 'visible' || editing) return;
    liveInboxReloadScheduled = true;
    window.setTimeout(() => location.reload(), 700);
  };

  document.querySelectorAll('[data-share-text], [data-share-url]').forEach((button) => {
    button.addEventListener('click', async () => {
      const url = button.dataset.shareUrl || '';
      const text = button.dataset.shareText || '';
      const title = button.dataset.shareTitle || 'SecretMe';
      try {
        if (navigator.share) {
          const shareData = { title, text };
          if (url) shareData.url = url;
          else if (!text) shareData.url = location.href;
          await navigator.share(shareData);
          return;
        }
        const copyValue = [text, url].filter(Boolean).join('\n');
        if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(copyValue);
        else {
          const temporary = document.createElement('textarea');
          temporary.value = copyValue; temporary.setAttribute('readonly', '');
          temporary.style.position = 'fixed'; temporary.style.opacity = '0';
          document.body.append(temporary); temporary.select(); document.execCommand('copy'); temporary.remove();
        }
        showLiveToast('Le lien est copié. Tu peux le partager.');
      } catch (error) {
        if (error?.name !== 'AbortError') showLiveToast('Le partage n’a pas abouti. Réessaie.');
      }
    });
  });
  let notificationCursor = Number(document.body.dataset.notificationCursor || 0);
  const initialNotificationCursor = notificationCursor;
  let notificationUnreadCount = Number(document.body.dataset.notificationUnreadCount || 0);
  const seenNotificationIds = new Set();
  const notificationMenus = [...document.querySelectorAll('[data-notification-menu]')];
  const renderNotificationPreview = (container, items) => {
    const fragment = document.createDocumentFragment();
    if (!items.length) {
      const empty = document.createElement('p');
      empty.className = 'notification-preview-empty';
      empty.textContent = 'Aucune notification pour le moment.';
      fragment.append(empty);
    } else {
      items.forEach((item) => {
        const link = document.createElement('a');
        link.className = 'notification-preview-item';
        link.href = `${appBase}/index.php?r=notifications`;
        const copy = document.createElement('span');
        const title = document.createElement('strong');
        const content = document.createElement('small');
        title.textContent = item.title || 'Notification';
        content.textContent = item.content || '';
        copy.append(title, content);
        const time = document.createElement('time');
        time.textContent = item.created || '';
        link.append(copy, time);
        fragment.append(link);
      });
    }
    container.replaceChildren(fragment);
  };
  const loadNotificationPreview = async (menu) => {
    const container = menu.querySelector('[data-notification-preview]');
    if (!container || menu.dataset.loading === '1') return;
    menu.dataset.loading = '1';
    const loading = document.createElement('p');
    loading.className = 'notification-preview-empty';
    loading.textContent = 'Chargement des notifications…';
    container.replaceChildren(loading);
    try {
      const response = await fetch(`${appBase}/index.php?r=notifications-preview`, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error('Notifications indisponibles.');
      renderNotificationPreview(container, data.items || []);
      notificationUnreadCount = Math.max(0, Number(data.unread || 0));
      document.body.dataset.notificationUnreadCount = String(notificationUnreadCount);
      document.querySelectorAll('[data-notification-count]').forEach((badge) => {
        badge.textContent = String(Math.min(9, notificationUnreadCount)) + (notificationUnreadCount > 9 ? '+' : '');
        badge.hidden = notificationUnreadCount < 1;
      });
      menu.querySelector('[data-notification-preview-count]')?.replaceChildren(document.createTextNode(`${notificationUnreadCount} non lue${notificationUnreadCount === 1 ? '' : 's'}`));
      menu.dataset.loadedAt = String(Date.now());
    } catch {
      const error = document.createElement('p');
      error.className = 'notification-preview-empty';
      error.textContent = 'Impossible de charger les notifications.';
      container.replaceChildren(error);
    } finally { delete menu.dataset.loading; }
  };
  notificationMenus.forEach((menu) => {
    const summary = menu.querySelector(':scope > summary');
    menu.addEventListener('toggle', () => {
      summary?.setAttribute('aria-expanded', menu.open ? 'true' : 'false');
      const loadedAt = Number(menu.dataset.loadedAt || 0);
      if (menu.open && Date.now() - loadedAt > 15000) void loadNotificationPreview(menu);
    });
  });
  const receiveLiveNotification = (item) => {
    const id = Number(item?.id || 0);
    if (id && (id <= initialNotificationCursor || seenNotificationIds.has(id))) return;
    if (id) { notificationCursor = Math.max(notificationCursor, id); seenNotificationIds.add(id); }
    if (id) {
      notificationUnreadCount += 1;
      document.body.dataset.notificationUnreadCount = String(notificationUnreadCount);
      document.querySelectorAll('[data-notification-count]').forEach((badge) => {
        badge.textContent = String(Math.min(9, notificationUnreadCount)) + (notificationUnreadCount > 9 ? '+' : '');
        badge.hidden = notificationUnreadCount < 1;
      });
    }
    notificationMenus.forEach((menu) => {
      menu.dataset.loadedAt = '0';
      if (menu.open) void loadNotificationPreview(menu);
    });
    if (document.body.dataset.route === 'inbox' && new URL(String(item?.url || ''), location.origin).searchParams.get('r') === 'message') refreshInboxForSecret();
    showLiveToast(item?.title || item?.titre, item?.url || '');
    playChime();
  };

  if (document.body.classList.contains('app-shell')) {
    const pollNotifications = async () => {
      if (document.visibilityState !== 'visible') return;
      try {
        const response = await fetch(`${appBase}/index.php?r=notifications-poll&after=${notificationCursor}`, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
        if (!response.ok) return;
        const data = await response.json();
        (data.items || []).forEach((item) => receiveLiveNotification(item));
        notificationCursor = Math.max(notificationCursor, Number(data.lastId || 0));
      } catch { /* Le Push reprend dès que la connexion revient. */ }
    };
    const realtime = window.SecretMeRealtime;
    const seenSecretIds = new Set();
    const receiveLiveSecret = (item) => {
      const id = Number(item?.id || 0);
      if (!id || seenSecretIds.has(id)) return;
      seenSecretIds.add(id);
      const count = Number(document.body.dataset.secretUnreadCount || 0) + 1;
      document.body.dataset.secretUnreadCount = String(count);
      document.querySelectorAll('[data-secret-unread]').forEach((badge) => {
        badge.textContent = String(Math.min(badge.closest('.mobile-nav') ? 9 : 99, count));
        badge.hidden = false;
      });
      const editing = document.activeElement?.matches('input, textarea, select, [contenteditable="true"]');
      if (document.body.dataset.route === 'inbox' && document.visibilityState === 'visible' && !editing) refreshInboxForSecret();
    };
    let notificationFallbackTimer = 0;
    const startNotificationFallback = () => {
      if (!notificationFallbackTimer) notificationFallbackTimer = window.setInterval(() => {
        if (!realtime?.isConnected()) void pollNotifications();
      }, 5000);
    };
    if (realtime) {
      realtime.on('notification:new', receiveLiveNotification);
      realtime.on('secret:new', receiveLiveSecret);
      realtime.on('connect', () => { if (notificationFallbackTimer) { window.clearInterval(notificationFallbackTimer); notificationFallbackTimer = 0; } void pollNotifications(); });
      realtime.on('disconnect', startNotificationFallback);
      realtime.on('connect_error', startNotificationFallback);
      realtime.connect();
      if (!realtime.isConnected()) startNotificationFallback();
    } else { void pollNotifications(); startNotificationFallback(); }
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') void pollNotifications(); });
    if ('serviceWorker' in navigator) navigator.serviceWorker.addEventListener('message', (event) => {
      if (event.data?.type === 'SECRETME_NOTIFICATION') receiveLiveNotification(event.data.notification || {});
    });
  }

  const pushPanel = document.querySelector('[data-push-settings]');
  if (pushPanel) {
    const enableButton = pushPanel.querySelector('[data-push-enable]');
    const disableButton = pushPanel.querySelector('[data-push-disable]');
    const status = pushPanel.querySelector('[data-push-status]');
    const publicKey = pushPanel.dataset.vapidKey || '';
    const csrf = document.body.dataset.csrfToken || '';
    const supportsPush = () => window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    const setStatus = (message) => { if (status) status.textContent = message; };
    const syncPushState = async () => {
      if (!supportsPush()) {
        setStatus('Le Push sur téléphone demande une adresse HTTPS. Sur une adresse locale en HTTP, le navigateur le bloque.');
        return;
      }
      if (pushPanel.dataset.pushReady !== '1' || !publicKey) {
        setStatus('Le service Push doit être configuré sur le serveur.');
        return;
      }
      try {
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.getSubscription();
        if (enableButton) enableButton.hidden = Boolean(subscription);
        if (disableButton) disableButton.hidden = !subscription;
        if (subscription) setStatus('Notifications actives sur cet appareil.');
        else if (Notification.permission === 'denied') setStatus('Les notifications sont bloquées. Autorise-les dans les réglages du navigateur.');
      } catch { setStatus('Le service de notifications n’est pas prêt sur ce navigateur.'); }
    };
    enableButton?.addEventListener('click', async () => {
      if (!supportsPush()) { syncPushState(); return; }
      if (!publicKey || pushPanel.dataset.pushReady !== '1') { setStatus('Le service Push doit être configuré sur le serveur.'); return; }
      try {
        const permissionRequest = Notification.permission === 'default' ? Notification.requestPermission() : Promise.resolve(Notification.permission);
        await unlockAudio();
        const permission = await permissionRequest;
        if (permission !== 'granted') { setStatus('Autorise les notifications pour les recevoir.'); return; }
        const registration = await navigator.serviceWorker.ready;
        let subscription = await registration.pushManager.getSubscription();
        if (!subscription) subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: base64UrlToBytes(publicKey) });
        const response = await fetch(`${appBase}/index.php?r=push-subscription`, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'subscribe', subscription: subscription.toJSON() }) });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || 'Impossible d’enregistrer cet appareil.');
        setStatus(result.message); await syncPushState();
      } catch (error) { setStatus(error.message || 'Impossible d’activer les notifications sur cet appareil.'); }
    });
    disableButton?.addEventListener('click', async () => {
      try {
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.getSubscription();
        if (!subscription) { await syncPushState(); return; }
        const endpoint = subscription.endpoint;
        await subscription.unsubscribe();
        const response = await fetch(`${appBase}/index.php?r=push-subscription`, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'unsubscribe', endpoint }) });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || 'Impossible de désactiver les notifications.');
        setStatus(result.message); await syncPushState();
      } catch (error) { setStatus(error.message || 'Impossible de désactiver les notifications.'); }
    });
    syncPushState();
  }

  const base64UrlToBytes = (value) => {
    const padding = '='.repeat((4 - value.length % 4) % 4);
    const binary = atob((value + padding).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(binary, (character) => character.charCodeAt(0));
  };

  const themeButton = document.querySelector('[data-theme-toggle]');
  const themeLabel = document.querySelector('[data-theme-label]');
  const readTheme = () => {
    try { return localStorage.getItem('secretme-theme') === 'light' ? 'light' : 'dark'; }
    catch { return document.documentElement.dataset.theme === 'light' ? 'light' : 'dark'; }
  };
  const applyTheme = (theme, persist = false) => {
    const selectedTheme = theme === 'light' ? 'light' : 'dark';
    document.documentElement.dataset.theme = selectedTheme;
    document.body.dataset.theme = selectedTheme;
    themeButton?.setAttribute('aria-pressed', selectedTheme === 'light' ? 'true' : 'false');
    if (themeLabel) themeLabel.textContent = selectedTheme === 'light' ? 'Clair' : 'Sombre';
    const themeColor = document.querySelector('meta[name="theme-color"]');
    if (themeColor) themeColor.content = selectedTheme === 'light' ? '#f6f1fa' : '#090610';
    if (persist) { try { localStorage.setItem('secretme-theme', selectedTheme); } catch { /* Le thème reste actif jusqu’au prochain chargement. */ } }
  };
  applyTheme(readTheme());
  themeButton?.addEventListener('click', () => applyTheme(document.documentElement.dataset.theme === 'light' ? 'dark' : 'light', true));
  window.addEventListener('storage', (event) => {
    if (event.key === 'secretme-theme') applyTheme(event.newValue === 'light' ? 'light' : 'dark');
  });

  document.querySelectorAll('[data-mention-form]').forEach((form) => {
    const suggestionBox = form.querySelector('[data-mention-suggestions]');
    const selectedBox = form.querySelector('[data-mention-selected]');
    const hiddenFields = form.querySelector('[data-mention-fields]');
    const message = form.querySelector('[data-mention-message]');
    const limit = Math.max(0, Number(form.dataset.mentionLimit || 0));
    const chosen = new Map();
    let activeInput = null;
    let tokenStart = -1;
    let requestId = 0;
    let debounce = 0;
    const textOfInputs = () => [...form.querySelectorAll('[data-mention-input]')].map((input) => input.value).join(' ');
    const clearSuggestions = () => { if (suggestionBox) { suggestionBox.replaceChildren(); suggestionBox.hidden = true; } };
    const renderChosen = () => {
      if (!selectedBox || !hiddenFields) return;
      selectedBox.replaceChildren();
      hiddenFields.replaceChildren();
      chosen.forEach((person, id) => {
        const chip = document.createElement('span');
        chip.className = 'mention-chip';
        const label = document.createElement('span');
        label.textContent = `@${person.pseudo}`;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.setAttribute('aria-label', `Retirer @${person.pseudo}`);
        remove.textContent = '×';
        remove.addEventListener('click', () => { chosen.delete(id); renderChosen(); });
        chip.append(label, remove);
        selectedBox.append(chip);
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'identifies[]';
        field.value = String(id);
        hiddenFields.append(field);
      });
    };
    const pruneMissing = () => {
      const allText = textOfInputs();
      let changed = false;
      chosen.forEach((person, id) => {
        const escaped = person.pseudo.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        if (!(new RegExp(`(^|[^\\p{L}\\p{N}_.-])@${escaped}(?![\\p{L}\\p{N}_.-])`, 'iu')).test(allText)) {
          chosen.delete(id);
          changed = true;
        }
      });
      if (changed) renderChosen();
    };
    const choose = (person) => {
      if (!activeInput || tokenStart < 0) return;
      if (!chosen.has(person.id) && chosen.size >= limit) {
        if (message) message.textContent = `Vous avez atteint la limite de ${limit} identifications. Passez à SecretMe Plus pour profiter de davantage d’identifications.`;
        clearSuggestions();
        return;
      }
      const caret = activeInput.selectionStart;
      const insertion = `@${person.pseudo} `;
      activeInput.value = activeInput.value.slice(0, tokenStart) + insertion + activeInput.value.slice(caret);
      const cursor = tokenStart + insertion.length;
      activeInput.focus();
      activeInput.setSelectionRange(cursor, cursor);
      chosen.set(person.id, person);
      if (message) message.textContent = '';
      renderChosen();
      clearSuggestions();
      pruneMissing();
    };
    const renderSuggestions = (items) => {
      if (!suggestionBox) return;
      suggestionBox.replaceChildren();
      items.forEach((person) => {
        const option = document.createElement('button');
        option.type = 'button';
        option.className = 'mention-option';
        option.setAttribute('role', 'option');
        const avatar = document.createElement('span');
        avatar.className = 'mention-avatar';
        if (person.avatar) {
          const image = document.createElement('img');
          image.src = person.avatar;
          image.alt = '';
          avatar.append(image);
        } else {
          avatar.textContent = (person.name || person.pseudo).trim().charAt(0).toUpperCase();
        }
        const copy = document.createElement('span');
        const name = document.createElement('strong');
        name.textContent = person.name;
        const pseudo = document.createElement('small');
        pseudo.textContent = `@${person.pseudo}`;
        copy.append(name, pseudo);
        option.append(avatar, copy);
        option.addEventListener('mousedown', (event) => event.preventDefault());
        option.addEventListener('click', () => choose(person));
        suggestionBox.append(option);
      });
      suggestionBox.hidden = items.length === 0;
    };
    const search = async (input) => {
      activeInput = input;
      const caret = input.selectionStart;
      const before = input.value.slice(0, caret);
      const match = before.match(/(?:^|[\s([{])@([\p{L}\p{N}_.-]*)$/u);
      if (!match) { clearSuggestions(); return; }
      tokenStart = before.length - match[0].length + match[0].lastIndexOf('@');
      const currentRequest = ++requestId;
      try {
        const url = new URL(`${appBase}/index.php`, location.origin);
        url.searchParams.set('r', 'identification-search');
        url.searchParams.set('q', match[1]);
        const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
        const result = await response.json();
        if (currentRequest !== requestId || activeInput !== input) return;
        if (!response.ok || !result.ok) throw new Error(result.message || 'Suggestions indisponibles.');
        renderSuggestions(result.items || []);
      } catch {
        if (currentRequest === requestId && message) message.textContent = 'Impossible de charger les suggestions pour le moment.';
        clearSuggestions();
      }
    };
    form.querySelectorAll('[data-mention-input]').forEach((input) => {
      input.addEventListener('input', () => {
        pruneMissing();
        if (message) message.textContent = '';
        window.clearTimeout(debounce);
        debounce = window.setTimeout(() => { void search(input); }, 120);
      });
      input.addEventListener('click', () => { void search(input); });
      input.addEventListener('keyup', (event) => {
        if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) void search(input);
      });
    });
    form.addEventListener('reset', () => {
      chosen.clear();
      renderChosen();
      clearSuggestions();
      if (message) message.textContent = '';
    });
    document.addEventListener('click', (event) => {
      if (!form.contains(event.target)) clearSuggestions();
    });
  });

  if ('serviceWorker' in navigator && location.protocol.startsWith('http')) {
    navigator.serviceWorker.register(`${appBase}/service-worker.js`, { scope: `${appBase}/`, updateViaCache: 'none' }).catch(() => {});
  }
});
