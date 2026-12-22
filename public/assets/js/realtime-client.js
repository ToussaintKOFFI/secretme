(() => {
  const body = document.body;
  const listeners = new Map();
  const joinedConversations = new Set();
  let socket = null;
  let connecting = null;
  let scriptPromise = null;
  let retryDelay = 2000;

  const dispatch = (name, detail) => (listeners.get(name) || []).forEach((listener) => listener(detail));

  const fetchToken = async () => {
    const appBase = body.dataset.appBase || '';
    const response = await fetch(`${appBase}/index.php?r=realtime-token`, {
      credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
    });
    const data = await response.json();
    if (!response.ok || !data.ok || !data.token || !data.url) throw new Error(data.message || 'Le service temps réel est indisponible.');
    return data;
  };

  const loadSocketClient = (url) => {
    if (window.io) return Promise.resolve();
    if (scriptPromise) return scriptPromise;
    scriptPromise = new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = `${url.replace(/\/$/, '')}/socket.io/socket.io.js`;
      script.async = true;
      script.onload = () => window.io ? resolve() : reject(new Error('La bibliothèque Socket.IO n’a pas été chargée.'));
      script.onerror = () => { script.remove(); scriptPromise = null; reject(new Error('Le serveur temps réel ne répond pas.')); };
      document.head.append(script);
    });
    return scriptPromise;
  };

  const postReceipt = async (action, conversationId, messageId) => {
    const appBase = body.dataset.appBase || '';
    const response = await fetch(`${appBase}/index.php?r=chat-receipt`, {
      method: 'POST', credentials: 'same-origin', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': body.dataset.csrfToken || '' },
      body: JSON.stringify({ action, conversationId, messageId }),
    });
    if (!response.ok) throw new Error('Accusé de réception refusé.');
    return response.json();
  };

  const joinConversation = (conversationId, callback) => {
    const id = Number(conversationId || 0);
    if (!id) { callback?.({ ok: false, message: 'Conversation invalide.' }); return; }
    joinedConversations.add(id);
    if (!socket?.connected) return;
    socket.emit('conversation:join', { conversationId: id }, (result) => {
      dispatch('conversation:joined', { conversationId: id, ...(result || {}) });
      callback?.(result || { ok: false });
    });
  };

  const connect = () => {
    if (!body.classList.contains('app-shell') || socket || connecting) return connecting || Promise.resolve(socket);
    connecting = (async () => {
      const credentials = await fetchToken();
      body.dataset.realtimeUrl = credentials.url;
      await loadSocketClient(credentials.url);
      socket = window.io(credentials.url, {
        auth: (callback) => {
          fetchToken().then((data) => callback({ token: data.token })).catch(() => callback({ token: '' }));
        },
        transports: ['websocket', 'polling'],
        reconnection: true,
        reconnectionAttempts: Infinity,
        reconnectionDelay: 1000,
        reconnectionDelayMax: 10000,
        timeout: 10000,
        withCredentials: false,
      });
      socket.onAny((eventName, ...args) => dispatch(eventName, args[0]));
      socket.on('connect', () => {
        retryDelay = 2000;
        joinedConversations.forEach((id) => socket.emit('conversation:join', { conversationId: id }, (result) => {
          dispatch('conversation:joined', { conversationId: id, ...(result || {}) });
        }));
        dispatch('connect', { recovered: Boolean(socket.recovered) });
      });
      socket.on('disconnect', (reason) => dispatch('disconnect', { reason }));
      socket.on('connect_error', (error) => dispatch('connect_error', { message: error?.message || 'Connexion interrompue.' }));
      connecting = null;
      return socket;
    })().catch((error) => {
      connecting = null;
      dispatch('connect_error', { message: error?.message || 'Le service temps réel est indisponible.' });
      window.setTimeout(() => { if (!socket) void connect(); }, retryDelay);
      retryDelay = Math.min(30000, retryDelay * 2);
      return null;
    });
    return connecting;
  };

  const realtime = {
    connect,
    on(name, listener) {
      if (!listeners.has(name)) listeners.set(name, []);
      listeners.get(name).push(listener);
      return () => listeners.set(name, (listeners.get(name) || []).filter((item) => item !== listener));
    },
    emit(name, payload, callback) {
      if (!socket?.connected) { callback?.({ ok: false, message: 'Connexion temps réel indisponible.' }); return false; }
      socket.emit(name, payload, callback);
      return true;
    },
    joinConversation,
    leaveConversation(conversationId) {
      const id = Number(conversationId || 0);
      joinedConversations.delete(id);
      if (socket?.connected) socket.emit('conversation:leave', { conversationId: id });
    },
    isConnected: () => Boolean(socket?.connected),
  };

  window.SecretMeRealtime = realtime;

  const updatePresence = (item) => {
    const userId = Number(item?.userId || 0);
    if (!userId) return;
    const elements = document.querySelectorAll(`[data-presence-user-id="${userId}"] [data-presence-label]`);
    if (!item.visible) { elements.forEach((element) => { element.textContent = ''; }); return; }
    let label = 'Hors ligne';
    if (item.online) label = 'En ligne';
    else if (item.lastSeen) {
      const date = new Date(`${String(item.lastSeen).replace(' ', 'T')}Z`);
      label = Number.isNaN(date.getTime()) ? 'Vu récemment' : `Vu le ${new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(date)}`;
    }
    elements.forEach((element) => { element.textContent = label; });
  };
  realtime.on('presence:snapshot', (items) => (items || []).forEach(updatePresence));
  realtime.on('presence:update', updatePresence);

  realtime.on('chat:incoming', (item) => {
    const message = item?.message;
    if (!message || Number(message.sender) === Number(body.dataset.userId || 0)) return;
    void postReceipt('distributed', Number(item.conversationId || 0), Number(message.id || 0)).catch(() => {});
  });
})();
