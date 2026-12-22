document.addEventListener('DOMContentLoaded', () => {
  const appBase = document.body.dataset.appBase || '';
  const csrf = document.body.dataset.csrfToken || '';
  const endpoint = (route, params = {}) => {
    const url = new URL(`${appBase}/index.php`, location.origin);
    url.searchParams.set('r', route);
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, String(value)));
    return url.toString();
  };
  const compactPreview = (value) => {
    const text = String(value || '').replace(/\s+/g, ' ').trim();
    const characters = Array.from(text);
    return characters.length > 64 ? `${characters.slice(0, 64).join('')}…` : text;
  };
  const realtime = window.SecretMeRealtime;
  const isAuthenticatedShell = document.body.classList.contains('app-shell');
  document.querySelectorAll('.chat-conversation-row').forEach((row) => {
    const menu = row.querySelector('.chat-conversation-menu');
    let pressTimer = 0;
    let longPressed = false;
    row.addEventListener('contextmenu', (event) => {
      event.preventDefault();
      if (menu) { menu.open = true; menu.querySelector(':scope > summary')?.focus(); }
    });
    row.addEventListener('pointerdown', (event) => {
      if (event.pointerType !== 'touch' || event.target.closest('.chat-conversation-menu')) return;
      pressTimer = window.setTimeout(() => {
        longPressed = true;
        if (menu) menu.open = true;
      }, 550);
    }, { passive: true });
    ['pointerup', 'pointercancel', 'pointermove'].forEach((name) => row.addEventListener(name, () => {
      window.clearTimeout(pressTimer);
      if (name === 'pointermove') longPressed = false;
    }, { passive: true }));
    row.addEventListener('click', (event) => {
      if (!longPressed) return;
      event.preventDefault();
      event.stopPropagation();
      longPressed = false;
    }, true);
  });
  const updateGlobalUnread = (value) => document.querySelectorAll('[data-chat-unread]').forEach((badge) => {
    const count = Math.max(0, Number(value || 0));
    badge.textContent = String(Math.min(badge.closest('.mobile-nav, .mobile-header') ? 9 : 99, count));
    badge.hidden = count < 1;
  });
  const syncGlobalUnread = async () => {
    try {
      const response = await fetch(endpoint('chat-unread'), { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      if (!response.ok) return;
      const data = await response.json();
      updateGlobalUnread(data.unread);
      document.body.dataset.chatUnreadCount = String(data.unread || 0);
    } catch { /* Le prochain événement ou retour au premier plan relancera la synchronisation. */ }
  };
  const updateConversationPreview = (item) => {
    const conversationId = Number(item?.conversationId || 0);
    const row = document.querySelector(`.chat-conversation-row[data-conversation-id="${conversationId}"]`);
    if (!row) return;
    if (row.dataset.pinned !== '1') {
      const firstUnpinned = row.parentElement?.querySelector('.chat-conversation-row[data-pinned="0"]');
      if (firstUnpinned && firstUnpinned !== row) row.parentElement.insertBefore(row, firstUnpinned);
    }
    const message = item.message || {};
    const preview = row.querySelector('.chat-conversation-preview');
    if (preview) preview.textContent = compactPreview(message.content || ({ image: 'Photo', video: 'Vidéo', audio: 'Message vocal', fichier: 'Fichier' }[message.type] || 'Nouveau message'));
    const time = row.querySelector('time');
    if (time) time.textContent = message.created || '';
    const activeId = Number(document.querySelector('[data-chat-thread]')?.dataset.conversationId || 0);
    if (activeId !== conversationId) {
      row.classList.add('has-unread');
      let badge = row.querySelector('.chat-unread-count');
      if (!badge) { badge = document.createElement('span'); badge.className = 'chat-unread-count'; row.append(badge); }
      badge.textContent = String(Math.min(99, Number(badge.textContent || 0) + 1));
    }
  };
  const refreshLiveModule = (route) => {
    if (document.body.dataset.route !== route || document.visibilityState !== 'visible') return;
    if (document.activeElement?.matches('input, textarea, select, [contenteditable="true"]')) return;
    window.setTimeout(() => location.reload(), 600);
  };
  if (realtime && isAuthenticatedShell) {
    realtime.on('connect', () => { void syncGlobalUnread(); });
    realtime.on('chat:incoming', (item) => { updateConversationPreview(item); void syncGlobalUnread(); });
    realtime.on('chat:pins:update', () => refreshLiveModule('chat'));
    realtime.on('chat:receipt', () => { void syncGlobalUnread(); });
    realtime.on('story:new', () => refreshLiveModule('stories'));
    realtime.on('post:new', (item) => { if (Number(item?.senderId) !== Number(document.body.dataset.userId || 0)) refreshLiveModule('posts'); });
    realtime.on('truth:update', (item) => { if (Number(item?.senderId) !== Number(document.body.dataset.userId || 0)) refreshLiveModule('truths'); });
    realtime.on('poll:update', (item) => { if (Number(item?.senderId) !== Number(document.body.dataset.userId || 0)) refreshLiveModule('polls'); });
    realtime.on('activity:new', (item) => {
      if (Number(item?.senderId) === Number(document.body.dataset.userId || 0)) return;
      if (document.body.dataset.route === 'activities') refreshLiveModule('activities');
      else if (document.body.dataset.route === 'calendar' && Number(new URL(location.href).searchParams.get('id')) === Number(item?.calendarId)) refreshLiveModule('calendar');
    });
    realtime.on('activity:update', (item) => {
      if (Number(item?.senderId) === Number(document.body.dataset.userId || 0)) return;
      const route = document.body.dataset.route;
      const id = Number(new URL(location.href).searchParams.get('id') || 0);
      if (route === 'activities' || (route === 'activity' && id === Number(item?.eventId)) || (route === 'calendar' && id === Number(item?.calendarId))) refreshLiveModule(route);
    });
    realtime.on('calendar:update', (item) => {
      if (Number(item?.senderId) === Number(document.body.dataset.userId || 0)) return;
      const route = document.body.dataset.route;
      if (route === 'moments' || (route === 'calendar' && Number(new URL(location.href).searchParams.get('id')) === Number(item?.calendarId))) refreshLiveModule(route);
    });
    realtime.on('album:update', (item) => {
      if (Number(item?.senderId) === Number(document.body.dataset.userId || 0)) return;
      const route = document.body.dataset.route;
      const id = Number(new URL(location.href).searchParams.get('id') || 0);
      if (route === 'albums' || (route === 'album' && id === Number(item?.albumId))) refreshLiveModule(route);
    });
    realtime.on('game:update', (item) => {
      if (Number(item?.senderId) === Number(document.body.dataset.userId || 0) || document.body.dataset.route !== 'games') return;
      const id = Number(new URL(location.href).searchParams.get('id') || 0);
      if (!id || id === Number(item?.gameId)) refreshLiveModule('games');
    });
    realtime.connect();
  }
  let unreadFallbackTimer = 0;
  const startUnreadFallback = () => {
    if (!unreadFallbackTimer) unreadFallbackTimer = window.setInterval(() => { if (!realtime?.isConnected()) void syncGlobalUnread(); }, 5000);
  };
  if (realtime && isAuthenticatedShell) {
    realtime.on('connect', () => { if (unreadFallbackTimer) { window.clearInterval(unreadFallbackTimer); unreadFallbackTimer = 0; } });
    realtime.on('disconnect', startUnreadFallback);
    realtime.on('connect_error', startUnreadFallback);
    if (!realtime.isConnected()) startUnreadFallback();
  } else if (isAuthenticatedShell) startUnreadFallback();
  if (isAuthenticatedShell) document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') void syncGlobalUnread(); });

  document.querySelectorAll('.mobile-create-menu').forEach((menu) => {
    document.addEventListener('click', (event) => {
      if (menu.open && !menu.contains(event.target)) menu.open = false;
    });
    menu.querySelectorAll('.mobile-create-panel a').forEach((link) => link.addEventListener('click', () => { menu.open = false; }));
  });

  const editor = document.querySelector('[data-story-editor]');
  if (editor) {
    const type = editor.querySelector('[data-story-type]');
    const textWrap = editor.querySelector('[data-story-text-wrap]');
    const text = editor.querySelector('[data-story-text]');
    const fileWrap = editor.querySelector('[data-story-file-wrap]');
    const file = editor.querySelector('[data-story-file]');
    const audience = editor.querySelector('[data-story-audience]');
    const audienceUsers = editor.querySelector('[data-story-audience-users]');
    const caption = editor.querySelector('[data-story-caption]');
    const dialog = document.querySelector('[data-story-preview-panel]');
    const preview = dialog?.querySelector('[data-story-preview-card]');
    const previewText = dialog?.querySelector('[data-story-preview-copy]');
    const previewImg = dialog?.querySelector('[data-story-preview-image]');
    const previewVideo = dialog?.querySelector('[data-story-preview-video]');
    let objectUrl = '';
    const sync = () => {
      const media = type.value !== 'texte';
      textWrap.hidden = media;
      text.required = !media;
      fileWrap.hidden = !media;
      file.required = media;
      file.accept = type.value === 'image' ? 'image/jpeg,image/png,image/webp' : (type.value === 'video' ? 'video/mp4,video/webm' : 'image/jpeg,image/png,image/webp,video/mp4,video/webm');
      audienceUsers.hidden = !['selectionnes', 'masquer'].includes(audience.value);
      if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = ''; }
      if (previewImg) { previewImg.hidden = true; previewImg.removeAttribute('src'); }
      if (previewVideo) { previewVideo.pause(); previewVideo.hidden = true; previewVideo.removeAttribute('src'); }
    };
    type.addEventListener('change', sync);
    audience.addEventListener('change', sync);
    file.addEventListener('change', () => {
      const selected = file.files?.[0];
      if (!selected) return;
      if (selected.size > 42_000_000) { file.value = ''; window.alert('Le fichier doit faire moins de 42 Mo.'); return; }
      if (type.value === 'image' && !selected.type.startsWith('image/')) { file.value = ''; window.alert('Choisis un fichier image.'); return; }
      if (type.value === 'video' && !selected.type.startsWith('video/')) { file.value = ''; window.alert('Choisis un fichier vidéo.'); return; }
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = URL.createObjectURL(selected);
    });
    editor.addEventListener('reset', () => setTimeout(() => { sync(); }, 0));
    sync();

    const openPreview = dialog?.querySelector('[data-story-preview-open]');
    openPreview?.addEventListener('click', () => {
      const color = editor.querySelector('[name="couleur_fond"]:checked')?.value || '#6813B8';
      const decoration = editor.querySelector('[name="decoration"]')?.value || 'none';
      if (preview) { preview.style.setProperty('--story-background', color); preview.dataset.decoration = decoration; }
      if (previewText) previewText.textContent = type.value === 'texte' ? text.value : '';
      const captionNode = dialog.querySelector('[data-story-preview-caption]');
      if (captionNode) captionNode.textContent = caption.value;
      const decorationNode = dialog.querySelector('[data-story-preview-decoration]');
      if (decorationNode) decorationNode.textContent = ({ sparkles: '✦  ✨  ✦', hearts: '💜   ♡   💜', confetti: '✦  🎉  ✦' })[decoration] || '';
      if (previewImg) { previewImg.hidden = true; previewImg.removeAttribute('src'); }
      if (previewVideo) { previewVideo.pause(); previewVideo.hidden = true; previewVideo.removeAttribute('src'); }
      if (type.value !== 'texte' && file.files?.[0]) {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = URL.createObjectURL(file.files[0]);
        if (type.value === 'image' && previewImg) { previewImg.src = objectUrl; previewImg.hidden = false; }
        if (type.value === 'video' && previewVideo) { previewVideo.src = objectUrl; previewVideo.hidden = false; }
      }
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else dialog.setAttribute('open', '');
    });
    dialog?.querySelectorAll('[data-story-preview-close]').forEach((button) => button.addEventListener('click', () => dialog.close?.()));
    dialog?.addEventListener('click', (event) => { if (event.target === dialog) dialog.close?.(); });
    editor.addEventListener('submit', (event) => {
      if (type.value === 'texte' && !text.value.trim()) { event.preventDefault(); text.focus(); }
      if (type.value !== 'texte' && !file.files?.length) { event.preventDefault(); file.focus(); }
    });
  }

  const player = document.querySelector('[data-story-viewer]');
  if (player) {
    let stories = [];
    try { stories = JSON.parse(document.querySelector('#story-player-data')?.textContent || '[]'); } catch { stories = []; }
    const stage = player.querySelector('[data-story-stage]');
    const copy = player.querySelector('[data-story-copy]');
    const image = player.querySelector('[data-story-image]');
    const video = player.querySelector('[data-story-video]');
    const caption = player.querySelector('[data-story-caption]');
    const identificationList = player.querySelector('[data-story-identifications]');
    const owner = player.querySelector('[data-story-owner]');
    const time = player.querySelector('[data-story-time]');
    const avatar = player.querySelector('[data-story-avatar]');
    const decoration = player.querySelector('[data-story-decoration]');
    const progress = [...player.querySelectorAll('[data-story-progress] i')];
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
    let current = 0;
    let started = performance.now();
    let duration = 6000;
    let paused = reducedMotion;
    let raf = 0;
    const idFields = player.querySelectorAll('[data-story-id]');
    const controls = player.querySelector('.story-viewer-footer');
    const ownerStats = player.querySelector('[data-story-owner-stats]');
    const csrfField = player.querySelector('[name="_csrf"]')?.value || csrf;
    const postAction = async (data) => {
      const form = new FormData();
      form.set('_csrf', csrfField); Object.entries(data).forEach(([key, value]) => form.set(key, value));
      return fetch(endpoint('story-action'), { method: 'POST', body: form, credentials: 'same-origin', headers: { Accept: 'application/json' } });
    };
    const syncForms = (story) => {
      idFields.forEach((field) => { field.value = String(story.id); });
      const reply = player.querySelector('[data-story-reply-form] input[name="contenu"]');
      if (reply) reply.placeholder = `Répondre à ${story.owner || 'cette story'}…`;
      player.querySelectorAll('[data-story-react-form] button[name="emoji"]').forEach((button) => button.setAttribute('aria-pressed', button.value === story.reaction ? 'true' : 'false'));
      if (ownerStats) {
        player.querySelector('[data-story-view-count]').textContent = String(story.views || 0);
        player.querySelector('[data-story-reaction-count]').textContent = String(story.reactions || 0);
        const list = player.querySelector('[data-story-viewer-list]');
        if (list) {
          list.replaceChildren();
          if (!(story.viewers || []).length) list.append(createStatusItem('Aucune vue pour le moment.'));
          (story.viewers || []).forEach((viewer) => {
            const row = document.createElement('li');
            row.textContent = viewer.nom_affiche || viewer.pseudonyme || 'Membre';
            const meta = document.createElement('small'); meta.textContent = `@${viewer.pseudonyme || ''} · ${viewer.viewed || ''}`; row.append(meta); list.append(row);
          });
        }
        const deleteId = player.querySelector('[data-story-delete-id]');
        if (deleteId) deleteId.value = String(story.id);
      }
    };
    const createStatusItem = (label) => { const item = document.createElement('li'); item.textContent = label; return item; };
    const setProgress = (fraction) => progress.forEach((bar, index) => {
      bar.classList.toggle('is-done', index < current);
      bar.style.width = index === current ? `${Math.max(0, Math.min(1, fraction)) * 100}%` : '';
    });
    const stopVideo = () => { video.pause(); video.removeAttribute('src'); video.load(); video.hidden = true; };
    const show = (index, markSeen = true) => {
      current = Math.max(0, Math.min(stories.length - 1, index));
      const story = stories[current];
      if (!story) return;
      cancelAnimationFrame(raf); stopVideo();
      stage.style.setProperty('--story-background', story.color || '#2B0D46');
      copy.textContent = story.type === 'texte' ? story.content || '' : '';
      copy.hidden = story.type !== 'texte';
      caption.textContent = story.caption || '';
      caption.hidden = !story.caption;
      if (identificationList) {
        identificationList.replaceChildren();
        (story.identifications || []).filter((person) => person.statut === 'approuvee').forEach((person) => {
          const link = document.createElement('a');
          link.href = endpoint('public-profile', { u: person.pseudonyme });
          const label = document.createElement('span');
          const name = document.createElement('strong');
          name.textContent = person.nom_affiche || person.pseudonyme || 'Membre';
          const pseudo = document.createElement('small');
          pseudo.textContent = `@${person.pseudonyme || ''}`;
          label.append(name, pseudo);
          link.setAttribute('aria-label', `Personne identifiée : ${name.textContent}, @${person.pseudonyme || ''}`);
          link.append(label);
          identificationList.append(link);
        });
        identificationList.hidden = identificationList.childElementCount === 0;
      }
      decoration.dataset.decoration = story.decoration || 'none';
      owner.textContent = story.owner || 'SecretMe'; time.textContent = story.created || '';
      if (story.avatar) { avatar.replaceChildren(); const picture = document.createElement('img'); picture.src = story.avatar; picture.alt = ''; avatar.append(picture); }
      else avatar.textContent = (story.owner || 'S').trim().charAt(0).toUpperCase();
      if (story.type === 'image' && story.media) { image.src = story.media; image.hidden = false; duration = 6000; }
      else { image.removeAttribute('src'); image.hidden = true; duration = 6000; }
      if (story.type === 'video' && story.media) { video.src = story.media; video.hidden = false; video.currentTime = 0; video.play().catch(() => { paused = true; }); duration = 10000; }
      if (story.isOwner) {
        player.querySelector('[data-story-reply-form]')?.setAttribute('hidden', '');
        player.querySelector('[data-story-reactions]')?.setAttribute('hidden', '');
        ownerStats?.removeAttribute('hidden');
      } else {
        player.querySelector('[data-story-reply-form]')?.removeAttribute('hidden');
        player.querySelector('[data-story-reactions]')?.removeAttribute('hidden');
        ownerStats?.setAttribute('hidden', '');
      }
      syncForms(story); started = performance.now(); setProgress(0);
      if (markSeen && !story.isOwner) postAction({ action: 'vue', story_id: story.id }).catch(() => {});
      tick(performance.now());
    };
    const next = () => { if (current < stories.length - 1) show(current + 1); else location.href = endpoint('stories'); };
    const prev = () => { if (current > 0) show(current - 1); else setProgress(0); };
    const tick = (now) => {
      if (paused || document.visibilityState !== 'visible') { raf = requestAnimationFrame(tick); return; }
      const elapsed = now - started;
      let fraction = Math.min(1, elapsed / duration);
      if (!video.hidden && Number.isFinite(video.duration) && video.duration > 0) fraction = video.currentTime / video.duration;
      setProgress(fraction);
      if (fraction >= 1 && (video.hidden || video.ended)) { next(); return; }
      raf = requestAnimationFrame(tick);
    };
    video.addEventListener('loadedmetadata', () => { if (Number.isFinite(video.duration) && video.duration > 0) duration = video.duration * 1000; });
    video.addEventListener('ended', next);
    player.querySelector('[data-story-next]')?.addEventListener('click', next);
    player.querySelector('[data-story-prev]')?.addEventListener('click', prev);
    player.querySelector('[data-story-pause]')?.addEventListener('click', (event) => { paused = !paused; event.currentTarget.textContent = paused ? '▶' : 'Ⅱ'; if (!video.hidden) paused ? video.pause() : video.play().catch(() => {}); if (!paused) started = performance.now() - (Number.parseFloat(progress[current]?.style.width || '0') / 100) * duration; });
    document.addEventListener('keydown', (event) => { if (event.key === 'ArrowRight') next(); if (event.key === 'ArrowLeft') prev(); if (event.key === ' ') { event.preventDefault(); player.querySelector('[data-story-pause]')?.click(); } });
    document.addEventListener('visibilitychange', () => { if (!video.hidden) document.visibilityState === 'hidden' ? video.pause() : (!paused && video.play().catch(() => {})); });
    player.querySelectorAll('[data-story-react-form]').forEach((form) => form.addEventListener('submit', async (event) => {
      event.preventDefault(); const button = event.submitter; if (!button) return;
      try { const response = await postAction({ action: 'reaction', story_id: stories[current].id, emoji: button.value }); const result = await response.json(); if (!response.ok || !result.ok) throw new Error(result.message || 'Réaction impossible.'); stories[current].reaction = result.reaction; stories[current].reactions = result.total; syncForms(stories[current]); }
      catch (error) { const status = player.querySelector('[data-story-status]'); if (status) status.textContent = error.message; else window.alert(error.message); }
    }));
    if (stories.length) show(0, false);
  }

  if (document.body.classList.contains('chat-thread-shell') && window.visualViewport) {
    const viewport = window.visualViewport;
    const updateChatViewport = () => document.documentElement.style.setProperty('--chat-viewport-height', `${Math.round(viewport.height)}px`);
    updateChatViewport();
    viewport.addEventListener('resize', updateChatViewport, { passive: true });
    viewport.addEventListener('scroll', updateChatViewport, { passive: true });
  }

  const thread = document.querySelector('[data-chat-thread]');
  if (thread) {
    const conversationId = Number(thread.dataset.conversationId || 0);
    const currentUserId = Number(thread.dataset.chatUser || 0);
    const isGroup = thread.dataset.group === '1';
    const scroll = thread.querySelector('[data-chat-scroll]');
    const sendForm = thread.querySelector('[data-chat-send]');
    const input = thread.querySelector('[data-chat-input]');
    const fileInput = thread.querySelector('[data-chat-file]');
    const viewOnceInput = thread.querySelector('[data-chat-view-once-input]');
    const viewOnceToggle = thread.querySelector('[data-chat-view-once-toggle]');
    const status = thread.querySelector('[data-chat-status]');
    const connectionState = thread.querySelector('[data-chat-connection]');
    const typingIndicator = thread.querySelector('[data-chat-typing]');
    const replyPanel = thread.querySelector('[data-chat-replying]');
    const replyId = thread.querySelector('[data-chat-reply-id]');
    let lastId = Number(thread.dataset.lastId || 0);
    let recorder = null;
    let chunks = [];
    let recordStream = null;
    const setStatus = (message) => { if (status) status.textContent = message; };
    const scrollBottom = () => { if (scroll) scroll.scrollTop = scroll.scrollHeight; };
    const create = (tag, className, text) => { const node = document.createElement(tag); if (className) node.className = className; if (text !== undefined && text !== null) node.textContent = text; return node; };
    const formInput = (form, name, value) => { const field = document.createElement('input'); field.type = 'hidden'; field.name = name; field.value = value; form.append(field); };
    const renderMessage = (message) => {
      const article = create('article', `chat-message${message.mine ? ' is-mine' : ''}${message.deleted ? ' is-deleted' : ''}`);
      article.dataset.chatMessage = ''; article.dataset.messageId = String(message.id);
      if (isGroup && !message.mine) article.append(create('small', 'chat-message-author', message.name || 'Membre'));
      const bubble = create('div', 'chat-bubble');
      if (message.reply) { const quote = create('div', 'chat-reply-quote'); quote.append(create('small', '','Réponse à un message'),create('span','',message.reply)); bubble.append(quote); }
      if (message.storyId) bubble.append(create('div','chat-story-quote','✦ Réponse à une story'));
      if (message.deleted) bubble.append(create('p','chat-deleted-copy','Ce message a été supprimé.'));
      else {
        if (message.viewOnce) {
          const preview=create('div','chat-view-once-preview'); preview.dataset.viewOncePreview='';
          preview.append(create('span','chat-view-once-symbol','1'));
          const copy=create('span','chat-view-once-copy');
          const canOpen=!message.mine&&message.viewOnceRecipient&&!message.viewOnceOpened;
          const label=message.mine?`${message.type==='video'?'Vidéo':'Photo'} · Vue unique envoyée`:canOpen?`${message.type==='video'?'Vidéo':'Photo'} · Vue unique`:message.viewOnceOpened&&message.type==='image'?'Photo ouverte':'Contenu expiré';
          copy.append(create('strong','',label),create('small','',canOpen?'Ouvre une seule fois':(message.mine?'Envoyé':'')));
          preview.append(copy);
          if(canOpen){const open=create('button','button button-small','Ouvrir');open.type='button';open.dataset.chatOpenOnce='';open.dataset.viewOnceType=message.type;preview.append(open);}
          bubble.append(preview);
        }
        else if (message.media && message.type === 'image') { const link = create('a','chat-media-image'); link.href=message.media; link.target='_blank'; link.rel='noopener'; const img=create('img'); img.src=message.media; img.alt='Image envoyée dans la conversation'; img.loading='lazy'; link.append(img); bubble.append(link); }
        else if (message.media && message.type === 'video') { const media=create('video','chat-media-video'); media.src=message.media; media.controls=true; media.playsInline=true; media.preload='metadata'; bubble.append(media); }
        else if (message.media && message.type === 'audio') { const media=create('audio','chat-media-audio'); media.src=message.media; media.controls=true; media.preload='metadata'; bubble.append(media); }
        else if (message.media) { const link=create('a','chat-file-link',''); link.href=message.media; link.target='_blank'; link.rel='noopener'; link.append(create('span','',message.fileName || 'Ouvrir le fichier')); bubble.append(link); }
        if (message.content) bubble.append(create('p','chat-message-content',message.content));
      }
      const footer=create('footer'); footer.append(create('time','',message.created || ''));
      if (message.edited) footer.append(create('small','','modifié'));
      if (message.mine && !message.deleted) { const receipt=create('span','chat-receipt',message.receipt==='lu'?'✓✓':(message.receipt==='distribue'?'✓✓':'✓')); receipt.dataset.receiptState=message.receipt||'envoye'; receipt.setAttribute('aria-label',message.receipt==='lu'?'Lu':(message.receipt==='distribue'?'Distribué':'Envoyé')); footer.append(receipt); }
      bubble.append(footer); article.append(bubble);
      if (!message.viewOnce&&message.reactions?.length) { const reactions=create('div','chat-message-reactions'); message.reactions.forEach((reaction)=>reactions.append(create('span','',`${reaction.emoji} ${reaction.total}`))); article.append(reactions); }
      if(message.viewOnce){article.classList.add('is-view-once');return article;}
      const actions=create('details','chat-message-actions'); const summary=create('summary','','···'); summary.setAttribute('aria-label','Actions du message'); actions.append(summary);
      const menu=create('div');
      const reply=create('button','','Répondre'); reply.type='button'; reply.dataset.chatReply=''; reply.dataset.replyId=String(message.id); reply.dataset.replyText=message.content || message.fileName || 'Message'; menu.append(reply);
      const copy=create('button','','Copier'); copy.type='button'; copy.dataset.chatCopy=message.content || ''; menu.append(copy);
      const reactionMenu=create('details','chat-reaction-picker'); reactionMenu.append(create('summary','','Réagir')); const emojiChoices=create('div');
      ['💜','❤️','😂','🔥','👏','😍'].forEach((emoji)=>{ const form=create('form'); form.method='post'; form.action=endpoint('chat-action'); formInput(form,'_csrf',csrf); formInput(form,'action','reagir'); formInput(form,'conversation_id',conversationId); formInput(form,'message_id',message.id); const button=create('button','',emoji); button.type='submit'; button.name='emoji'; button.value=emoji; form.append(button); emojiChoices.append(form); });
      reactionMenu.append(emojiChoices); menu.append(reactionMenu); actions.append(menu); article.append(actions); return article;
    };
    const append = (message) => { if (!scroll || document.querySelector(`[data-message-id="${message.id}"]`)) return; const first = scroll.querySelector('.chat-first-message'); first?.remove(); scroll.append(renderMessage(message)); lastId=Math.max(lastId,Number(message.id)); thread.dataset.lastId=String(lastId); scrollBottom(); };
    const updateUnread = (value) => document.querySelectorAll('[data-chat-unread]').forEach((badge)=>{ const count=Number(value||0); badge.textContent=String(Math.min(badge.closest('.mobile-nav, .mobile-header')?9:99,count)); badge.hidden=count<1; });
    const markRead = async (before) => {
      const response = await fetch(endpoint('chat-receipt'), { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'read', conversationId, before }) });
      if (!response.ok) throw new Error('Accusé de lecture refusé.');
      void syncGlobalUnread();
    };
    const applyReceipts = (receipts = []) => receipts.forEach((item) => {
      const receipt = document.querySelector(`[data-message-id="${Number(item.id)}"] [data-receipt-state]`);
      if (!receipt) return;
      const state = item.state || 'envoye';
      receipt.dataset.receiptState = state;
      receipt.textContent = state === 'envoye' ? '✓' : '✓✓';
      receipt.setAttribute('aria-label', state === 'lu' ? 'Lu' : (state === 'distribue' ? 'Distribué' : 'Envoyé'));
    });
    const updateReactions = (item) => {
      const article = document.querySelector(`[data-message-id="${Number(item.messageId)}"]`);
      if (!article) return;
      let list = article.querySelector('.chat-message-reactions');
      if (!item.reactions?.length) { list?.remove(); return; }
      if (!list) { list = create('div', 'chat-message-reactions'); article.insertBefore(list, article.querySelector('.chat-message-actions')); }
      list.replaceChildren(...item.reactions.map((reaction) => create('span', '', `${reaction.emoji} ${reaction.total}`)));
    };
    const setViewOnceMode = (enabled) => {
      if(viewOnceInput)viewOnceInput.value=enabled?'1':'0';
      if(input){input.readOnly=enabled;input.placeholder=enabled?'Envoie le texte séparément…':'Écrire un message…';}
      viewOnceToggle?.classList.toggle('is-active',enabled);
      viewOnceToggle?.setAttribute('aria-pressed',enabled?'true':'false');
      viewOnceToggle?.setAttribute('aria-label',enabled?'Désactiver l’envoi en vue unique':'Activer l’envoi en vue unique');
      viewOnceToggle?.setAttribute('title',enabled?'Vue unique activée':'Envoi classique');
    };
    const resetComposer = () => { if(input){ input.value=''; input.style.height=''; } if(fileInput){fileInput.value='';fileInput.multiple=false;} if(replyId) replyId.value=''; replyPanel?.setAttribute('hidden',''); setViewOnceMode(false); };
    const sendButton = sendForm?.querySelector('button[type="submit"]');
    const send = async (formData) => {
      if (sendButton) sendButton.disabled = true;
      setStatus('Envoi…');
      try {
        const response=await fetch(sendForm.getAttribute('action')||location.href,{method:'POST',body:formData,credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':document.body.dataset.csrfToken||''}});
        const contentType=response.headers.get('content-type')||'';
        const result=contentType.includes('application/json')?await response.json():null;
        if(!result)throw new Error(response.status===419?'Ta session a expiré. Recharge la page puis réessaie.':'Le serveur a renvoyé une réponse inattendue. Recharge la page puis réessaie.');
        if(!response.ok||!result.ok)throw new Error(result.message||'Le message n’a pas pu être envoyé.');
        (result.messages||[result.message]).filter(Boolean).forEach(append); resetComposer(); setStatus('Message envoyé.');
      } catch(error) { setStatus(error.message||'Connexion impossible. Vérifie ta connexion puis réessaie.'); }
      finally { if (sendButton) sendButton.disabled = false; }
    };
    sendForm?.addEventListener('submit',(event)=>{ event.preventDefault(); void send(new FormData(sendForm)); });
    input?.addEventListener('input',()=>{input.style.height='auto';input.style.height=`${Math.min(input.scrollHeight,130)}px`;});
    input?.addEventListener('keydown',(event)=>{ if(event.key==='Enter'&&!event.shiftKey&&!event.isComposing){event.preventDefault();sendForm.requestSubmit();} });
    thread.querySelector('[data-chat-emoji]')?.addEventListener('click',()=>{input.value+=`${input.value?' ':''}💜`;input.focus();input.dispatchEvent(new Event('input'));});
    const chooseAttachment = (accept, kind, multiple=false) => { if (!fileInput) return; if(kind!=='media')setViewOnceMode(false); fileInput.accept = accept; fileInput.multiple=multiple; fileInput.dataset.chatKind = kind; fileInput.removeAttribute('capture'); fileInput.click(); };
    thread.querySelector('[data-chat-image]')?.addEventListener('click',()=>chooseAttachment('image/jpeg,image/png,image/webp','media',true));
    thread.querySelector('[data-chat-video]')?.addEventListener('click',()=>chooseAttachment('video/mp4,video/webm','media'));
    thread.querySelector('[data-chat-attach]')?.addEventListener('click',()=>chooseAttachment('application/pdf,text/plain','file'));
    viewOnceToggle?.addEventListener('click',()=>{
      const enabled=viewOnceInput?.value!=='1';
      if(enabled&&input?.value.trim()){setStatus('Envoie d’abord ton texte, puis active la vue unique pour les médias.');return;}
      if(enabled&&replyId){replyId.value='';replyPanel?.setAttribute('hidden','');}
      setViewOnceMode(enabled);
    });
    fileInput?.addEventListener('change',()=>{if(fileInput.files?.length){const mode=fileInput.dataset.chatKind==='media'?'media':'file';const files=[...fileInput.files];const summary=files.length>1?`${files.length} photos sélectionnées`:files[0].name;setStatus(`${summary}${viewOnceInput?.value==='1'?' · Vue unique':''}`);setActivity(mode,true);if(activityTimer)window.clearTimeout(activityTimer);activityTimer=window.setTimeout(()=>setActivity(mode,false),10000);}});
    thread.querySelector('[data-chat-reply-cancel]')?.addEventListener('click',resetComposer);
    const viewOnceDialog=thread.querySelector('[data-view-once-dialog]');
    const viewOnceStage=viewOnceDialog?.querySelector('[data-view-once-stage]');
    let activeViewOnceUrl=null;
    let activeViewOnceMessage=null;
    let activeViewOnceElement=null;
    const updateViewOnceStatus=(article,type,label)=>{
      const preview=article?.querySelector('[data-view-once-preview]');
      if(!preview)return;
      const symbol=create('span','chat-view-once-symbol','1');
      symbol.setAttribute('aria-hidden','true');
      const copy=create('span','chat-view-once-copy');
      copy.append(create('strong','',label));
      preview.replaceChildren(symbol,copy);
    };
    const clearViewOnceMedia=()=>{
      if(activeViewOnceElement instanceof HTMLVideoElement){activeViewOnceElement.pause();activeViewOnceElement.removeAttribute('src');activeViewOnceElement.load();}
      viewOnceStage?.replaceChildren();
      activeViewOnceElement=null;
      if(activeViewOnceUrl){URL.revokeObjectURL(activeViewOnceUrl);activeViewOnceUrl=null;}
      if(activeViewOnceMessage){updateViewOnceStatus(activeViewOnceMessage.article,activeViewOnceMessage.type,activeViewOnceMessage.type==='image'?'Photo ouverte':'Contenu expiré');activeViewOnceMessage=null;}
    };
    viewOnceDialog?.addEventListener('close',clearViewOnceMedia);
    viewOnceDialog?.querySelector('[data-view-once-close]')?.addEventListener('click',()=>viewOnceDialog.close());
    viewOnceDialog?.addEventListener('contextmenu',(event)=>event.preventDefault());
    thread.addEventListener('click',async(event)=>{
      const button=event.target.closest('[data-chat-open-once]');
      if(!button||!thread.contains(button))return;
      const article=button.closest('[data-chat-message]');
      const messageId=Number(article?.dataset.messageId||0);
      const type=button.dataset.viewOnceType==='video'?'video':'image';
      if(!messageId)return;
      button.disabled=true;
      setStatus('Ouverture du contenu…');
      try{
        const response=await fetch(endpoint('chat-open-once'),{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'*/*','Content-Type':'application/json','X-CSRF-Token':document.body.dataset.csrfToken||''},body:JSON.stringify({messageId})});
        if(!response.ok){
          const result=await response.json().catch(()=>({}));
          updateViewOnceStatus(article,type,'Contenu expiré');
          throw new Error(result.message||'Contenu expiré.');
        }
        const blob=await response.blob();
        if(document.visibilityState!=='visible')throw new Error('Contenu expiré.');
        const mime=blob.type||response.headers.get('Content-Type')||'';
        if(!(mime.startsWith('image/')||mime.startsWith('video/')))throw new Error('Ce média ne peut pas être affiché.');
        activeViewOnceUrl=URL.createObjectURL(blob);
        activeViewOnceMessage={article,type};
        const imageMode=mime.startsWith('image/');
        if(!viewOnceStage)throw new Error('Ce navigateur ne peut pas afficher ce média.');
        activeViewOnceElement=document.createElement(imageMode?'img':'video');
        if(imageMode){activeViewOnceElement.alt='Photo reçue en vue unique';}
        else{
          activeViewOnceElement.controls=true;
          activeViewOnceElement.controlsList='nodownload';
          activeViewOnceElement.disablePictureInPicture=true;
          activeViewOnceElement.disableRemotePlayback=true;
          activeViewOnceElement.playsInline=true;
        }
        activeViewOnceElement.src=activeViewOnceUrl;
        viewOnceStage.replaceChildren(activeViewOnceElement);
        viewOnceDialog?.showModal();
        setStatus('Contenu ouvert en vue unique.');
      }catch(error){
        if(activeViewOnceUrl)clearViewOnceMedia();
        if(!article.querySelector('[data-view-once-state]'))updateViewOnceStatus(article,type,'Contenu expiré');
        setStatus(error.message||'Ce contenu n’est plus disponible.');
      }
    });
    document.addEventListener('click',async(event)=>{
      const reply=event.target.closest('[data-chat-reply]');
      if(reply&&thread.contains(reply)){replyId.value=reply.dataset.replyId||'';thread.querySelector('[data-chat-reply-label]').textContent=reply.dataset.replyText||'message';replyPanel.hidden=false;input.focus();return;}
      const copy=event.target.closest('[data-chat-copy]');
      if(copy&&thread.contains(copy)){const text=copy.dataset.chatCopy||'';try{await navigator.clipboard.writeText(text);setStatus('Message copié.');}catch{setStatus('Copie indisponible sur ce navigateur.');}}
    });
    const recordButton=thread.querySelector('[data-chat-record]');
    recordButton?.addEventListener('click',async()=>{
      if(recorder?.state==='recording'){recorder.stop();setActivity('media',false);recordButton.classList.remove('is-recording');recordButton.setAttribute('aria-label','Enregistrer un message vocal');return;}
      setViewOnceMode(false);
      if(!navigator.mediaDevices?.getUserMedia||!window.MediaRecorder){setStatus('Les messages vocaux ne sont pas pris en charge par ce navigateur.');return;}
      try{recordStream=await navigator.mediaDevices.getUserMedia({audio:true});chunks=[];recorder=new MediaRecorder(recordStream);recorder.addEventListener('dataavailable',(event)=>{if(event.data.size)chunks.push(event.data);});recorder.addEventListener('stop',()=>{setActivity('media',false);const blob=new Blob(chunks,{type:recorder.mimeType||'audio/webm'});recordStream?.getTracks().forEach((track)=>track.stop());recordStream=null;const data=new FormData(sendForm);data.delete('media');data.set('media',blob,`message-vocal.${blob.type.includes('ogg')?'ogg':'webm'}`);data.set('voice','1');void send(data);});recorder.start();setActivity('media',true);recordButton.classList.add('is-recording');recordButton.setAttribute('aria-label','Arrêter le message vocal');setStatus('Enregistrement vocal… Appuie encore pour envoyer.');}catch{setStatus('Autorise le microphone pour enregistrer un message vocal.');}
    });
    let threadSyncInFlight = false;
    const syncThread = async () => {
      if (document.visibilityState !== 'visible' || threadSyncInFlight) return;
      threadSyncInFlight = true;
      try {
        const response = await fetch(endpoint('chat-poll', { c: conversationId, after: lastId }), { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
        if (!response.ok) return;
        const data = await response.json();
        (data.items || []).forEach(append);
        applyReceipts(data.receipts || []);
        updateUnread(data.unread);
        document.body.dataset.chatUnreadCount = String(data.unread || 0);
      } catch { /* La synchronisation reprend à la reconnexion ou au retour sur l’onglet. */ }
      finally { threadSyncInFlight = false; }
    };
    let fallbackTimer = 0;
    const startFallbackSync = () => {
      if (!fallbackTimer) fallbackTimer = window.setInterval(() => { if (!realtime?.isConnected()) void syncThread(); }, 3000);
    };
    const stopTyping = () => { if (typingTimer) window.clearTimeout(typingTimer); typingTimer = 0; realtime?.emit('chat:typing', { conversationId, active: false }); };
    let typingTimer = 0;
    let connectionTimer = 0;
    let activityTimer = 0;
    const setActivity = (mode, active) => realtime?.emit('chat:activity', { conversationId, mode, active });
    input?.addEventListener('input', () => {
      input.style.height = 'auto'; input.style.height = `${Math.min(input.scrollHeight,130)}px`;
      realtime?.emit('chat:typing', { conversationId, active: Boolean(input.value.trim()) });
      if (typingTimer) window.clearTimeout(typingTimer);
      if (input.value.trim()) typingTimer = window.setTimeout(stopTyping, 900);
    });
    realtime?.joinConversation(conversationId);
    realtime?.on('connect', () => { if (fallbackTimer) { window.clearInterval(fallbackTimer); fallbackTimer = 0; } void syncThread(); if (connectionState) { connectionState.textContent = 'Connexion rétablie.'; connectionState.hidden = false; window.clearTimeout(connectionTimer); connectionTimer = window.setTimeout(() => { connectionState.hidden = true; }, 2200); } });
    realtime?.on('disconnect', () => { startFallbackSync(); if (connectionState) { connectionState.textContent = 'Connexion interrompue. Reconnexion…'; connectionState.hidden = false; } });
    realtime?.on('connect_error', () => { startFallbackSync(); if (connectionState) { connectionState.textContent = 'Le chat temps réel est indisponible. Nouvelle tentative…'; connectionState.hidden = false; } });
    realtime?.on('conversation:joined', (item) => { if (Number(item?.conversationId) === conversationId && !item.ok && connectionState) { connectionState.textContent = item.message || 'Cette conversation n’est plus accessible.'; connectionState.hidden = false; } });
    realtime?.on('chat:message', (item) => {
      if (Number(item?.conversationId) !== conversationId || !item.message) return;
      const incoming={...item.message,mine:Number(item.message.sender)===currentUserId};
      if(incoming.viewOnce&&!incoming.mine)incoming.viewOnceRecipient=true;
      append(incoming);
      if (!item.message.mine && document.visibilityState === 'visible') void markRead(Number(item.message.id)).catch(() => {});
    });
    realtime?.on('chat:receipt', (item) => { if (Number(item?.conversationId) === conversationId) applyReceipts((item.messageIds || []).map((id) => ({ id, state: item.state }))); });
    realtime?.on('chat:edited', (item) => {
      const article = document.querySelector(`[data-message-id="${Number(item.messageId)}"]`);
      if (!article) return;
      let copy = article.querySelector('.chat-message-content');
      if (!copy) { copy = create('p', 'chat-message-content'); article.querySelector('.chat-bubble')?.append(copy); }
      copy.textContent = item.content || '';
      let edited = article.querySelector('footer small');
      if (!edited) { edited = create('small', '', 'modifié'); article.querySelector('.chat-bubble footer')?.append(edited); }
    });
    realtime?.on('chat:deleted', (item) => {
      const article = document.querySelector(`[data-message-id="${Number(item.messageId)}"]`);
      if (!article) return;
      if(activeViewOnceMessage?.article===article)viewOnceDialog?.close();
      article.classList.add('is-deleted');
      const bubble = article.querySelector('.chat-bubble');
      bubble?.querySelectorAll('.chat-media-image,video,audio,.chat-file-link,.chat-view-once-preview,.chat-message-content,.chat-reply-quote,.chat-story-quote').forEach((node) => node.remove());
      if (bubble && !bubble.querySelector('.chat-deleted-copy')) bubble.prepend(create('p', 'chat-deleted-copy', 'Ce message a été supprimé.'));
      article.querySelector('.chat-message-reactions')?.remove();
    });
    realtime?.on('chat:reactions', updateReactions);
    realtime?.on('chat:typing', (item) => {
      if (Number(item?.conversationId) !== conversationId || Number(item.userId) === currentUserId || !typingIndicator) return;
      typingIndicator.textContent = item.active ? `${item.name || 'Un membre'} écrit…` : '';
      typingIndicator.hidden = !item.active;
    });
    realtime?.on('chat:activity', (item) => {
      if (Number(item?.conversationId) !== conversationId || Number(item.userId) === currentUserId || !typingIndicator) return;
      typingIndicator.textContent = item.active ? `${item.name || 'Un membre'} ${item.mode === 'media' ? 'enregistre un message vocal…' : 'prépare un fichier…'}` : '';
      typingIndicator.hidden = !item.active;
    });
    document.addEventListener('visibilitychange', () => { if(document.visibilityState==='hidden'&&viewOnceDialog?.open)viewOnceDialog.close(); if (document.visibilityState === 'visible') void syncThread(); });
    if (!realtime?.isConnected()) startFallbackSync();
    void syncThread();
    scrollBottom();
  }
});
