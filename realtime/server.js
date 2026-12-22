'use strict';

const { createHmac, randomBytes, timingSafeEqual } = require('node:crypto');
const { mkdirSync, readFileSync, writeFileSync } = require('node:fs');
const { createServer } = require('node:http');
const path = require('node:path');
const mysql = require('mysql2/promise');
const { Server } = require('socket.io');

const isProduction = process.env.NODE_ENV === 'production';
const configuredSecret = process.env.REALTIME_SECRET || process.env.APP_KEY || '';
if (isProduction && configuredSecret.length < 32) throw new Error('Set REALTIME_SECRET to a random value of at least 32 characters in production.');
const secretFile = path.resolve(__dirname, '..', 'storage', 'realtime.secret');
const getLocalSecret = () => {
  try {
    const existing = readFileSync(secretFile, 'utf8').trim();
    if (existing.length >= 32) return existing;
  } catch { /* Création locale au premier lancement. */ }
  mkdirSync(path.dirname(secretFile), { recursive: true });
  const generated = randomBytes(48).toString('hex');
  try { writeFileSync(secretFile, `${generated}\n`, { encoding: 'utf8', flag: 'wx', mode: 0o600 }); }
  catch (error) { if (error.code !== 'EEXIST') throw error; }
  const persisted = readFileSync(secretFile, 'utf8').trim();
  if (persisted.length < 32) throw new Error('The local realtime secret must contain at least 32 characters.');
  return persisted;
};
const secret = configuredSecret || getLocalSecret();

const allowedOrigins = new Set((process.env.REALTIME_ALLOWED_ORIGINS || 'http://localhost,http://127.0.0.1')
  .split(',').map((origin) => origin.trim()).filter(Boolean));
const pool = mysql.createPool({
  host: process.env.DB_HOST || '127.0.0.1',
  port: Number(process.env.DB_PORT || 3306),
  database: process.env.DB_NAME || 'secretme',
  user: process.env.DB_USER || 'root',
  password: process.env.DB_PASSWORD || '',
  waitForConnections: true,
  connectionLimit: Number(process.env.REALTIME_DB_POOL_SIZE || 10),
  queueLimit: 100,
  charset: 'utf8mb4',
  enableKeepAlive: true,
  keepAliveInitialDelay: 0,
});

const conversationEventNames = new Set([
  'chat:message', 'chat:receipt', 'chat:edited', 'chat:deleted', 'chat:reactions',
  'chat:members_changed', 'story:new', 'story:deleted', 'activity:new', 'game:update',
]);
const userEventNames = new Set(['notification:new', 'secret:new', 'story:new', 'story:deleted', 'activity:new', 'activity:update', 'calendar:update', 'album:update', 'game:update']);
const feedEventNames = new Set(['post:new', 'activity:new', 'activity:update', 'poll:update', 'truth:update']);
const onlineUsers = new Map();
const presenceVisibility = new Map();
const typingTimers = new Map();
const lastTypingAt = new Map();

const conversationRoom = (id) => `conversation:${Number(id)}`;
const userRoom = (id) => `user:${Number(id)}`;
const positiveId = (value) => Number.isSafeInteger(Number(value)) && Number(value) > 0;
const sendJson = (response, status, data) => {
  response.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store' });
  response.end(JSON.stringify(data));
};

const decodeToken = (token) => {
  if (typeof token !== 'string' || token.length > 2048) throw new Error('invalid credentials');
  const [encodedPayload, receivedSignature, extra] = token.split('.');
  if (!encodedPayload || !receivedSignature || extra !== undefined) throw new Error('invalid credentials');
  const expected = createHmac('sha256', secret).update(encodedPayload).digest();
  let signature;
  try { signature = Buffer.from(receivedSignature.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - receivedSignature.length % 4) % 4), 'base64'); }
  catch { throw new Error('invalid credentials'); }
  if (signature.length !== expected.length || !timingSafeEqual(signature, expected)) throw new Error('invalid credentials');
  let claims;
  try { claims = JSON.parse(Buffer.from(encodedPayload.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - encodedPayload.length % 4) % 4), 'base64').toString('utf8')); }
  catch { throw new Error('invalid credentials'); }
  const now = Math.floor(Date.now() / 1000);
  if (claims?.iss !== 'SecretMe' || !positiveId(claims.sub) || !Number.isInteger(claims.exp) || claims.exp <= now || claims.iat > now + 60) throw new Error('invalid credentials');
  return { userId: Number(claims.sub) };
};

const activeUser = async (userId) => {
  const [rows] = await pool.execute(
    "SELECT u.id,u.statut,u.supprime_le,p.nom_affiche,p.presence_visible,p.derniere_activite_le FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE u.id=? AND u.statut='actif' AND u.supprime_le IS NULL LIMIT 1",
    [userId],
  );
  return rows[0] || null;
};

const activeConversationMembers = async (conversationId) => {
  const [rows] = await pool.execute(
    `SELECT DISTINCT cp.utilisateur_id AS id
       FROM conversation_participants cp
       JOIN conversations c ON c.id=cp.conversation_id
       JOIN utilisateurs u ON u.id=cp.utilisateur_id AND u.statut='actif' AND u.supprime_le IS NULL
      WHERE cp.conversation_id=? AND cp.quitte_le IS NULL
        AND (c.type<>'direct' OR NOT EXISTS (
          SELECT 1 FROM blocages b
           WHERE (b.utilisateur_id=c.direct_user_min AND b.utilisateur_bloque_id=c.direct_user_max)
              OR (b.utilisateur_id=c.direct_user_max AND b.utilisateur_bloque_id=c.direct_user_min)
        ))`,
    [conversationId],
  );
  return rows.map((row) => Number(row.id));
};

const hasMembership = async (conversationId, userId) => {
  const [rows] = await pool.execute(
    `SELECT 1
       FROM conversation_participants cp
       JOIN conversations c ON c.id=cp.conversation_id
       JOIN utilisateurs u ON u.id=cp.utilisateur_id AND u.statut='actif' AND u.supprime_le IS NULL
      WHERE cp.conversation_id=? AND cp.utilisateur_id=? AND cp.quitte_le IS NULL
        AND (c.type<>'direct' OR NOT EXISTS (
          SELECT 1 FROM blocages b
           WHERE (b.utilisateur_id=c.direct_user_min AND b.utilisateur_bloque_id=c.direct_user_max)
              OR (b.utilisateur_id=c.direct_user_max AND b.utilisateur_bloque_id=c.direct_user_min)
        )) LIMIT 1`,
    [conversationId, userId],
  );
  return Boolean(rows.length);
};

const presenceContacts = async (userId) => {
  const [rows] = await pool.execute(
    `SELECT DISTINCT other.utilisateur_id AS userId,p.presence_visible AS visible,p.derniere_activite_le AS lastSeen
       FROM conversation_participants mine
       JOIN conversation_participants other ON other.conversation_id=mine.conversation_id AND other.utilisateur_id<>mine.utilisateur_id AND other.quitte_le IS NULL
       JOIN conversations c ON c.id=mine.conversation_id
       JOIN utilisateurs u ON u.id=other.utilisateur_id AND u.statut='actif' AND u.supprime_le IS NULL
       LEFT JOIN profils p ON p.utilisateur_id=other.utilisateur_id
      WHERE mine.utilisateur_id=? AND mine.quitte_le IS NULL
        AND (c.type<>'direct' OR NOT EXISTS (
          SELECT 1 FROM blocages b
           WHERE (b.utilisateur_id=c.direct_user_min AND b.utilisateur_bloque_id=c.direct_user_max)
              OR (b.utilisateur_id=c.direct_user_max AND b.utilisateur_bloque_id=c.direct_user_min)
        ))`,
    [userId],
  );
  return rows.map((row) => ({ userId: Number(row.userId), visible: Boolean(row.visible), lastSeen: row.lastSeen || null }));
};

const contactIds = async (userId) => (await presenceContacts(userId)).map((item) => item.userId);

const broadcastPresence = async (io, userId, online) => {
  if (!presenceVisibility.get(userId)) return;
  const user = await activeUser(userId);
  const contacts = await contactIds(userId);
  const payload = {
    userId,
    name: user?.nom_affiche || 'Contact',
    visible: true,
    online,
    lastSeen: online ? null : user?.derniere_activite_le || null,
  };
  contacts.forEach((contactId) => io.to(userRoom(contactId)).emit('presence:update', payload));
};

const sendPresenceSnapshot = async (io, socket, userId) => {
  const contacts = await presenceContacts(userId);
  const visible = contacts.filter((item) => item.visible);
  const states = await Promise.all(visible.map(async (item) => {
    const user = await activeUser(item.userId);
    return {
      userId: item.userId,
      visible: true,
      online: (onlineUsers.get(item.userId) || 0) > 0,
      lastSeen: (onlineUsers.get(item.userId) || 0) > 0 ? null : item.lastSeen,
      name: user?.nom_affiche || 'Contact',
    };
  }));
  socket.emit('presence:snapshot', states);
};

const pruneConversationRoom = async (io, conversationId) => {
  const allowed = new Set(await activeConversationMembers(conversationId));
  const room = conversationRoom(conversationId);
  const sockets = await io.in(room).fetchSockets();
  await Promise.all(sockets.filter((socket) => !allowed.has(Number(socket.data.userId))).map((socket) => socket.leave(room)));
  return [...allowed];
};

const broadcastConversation = async (io, conversationId, eventName, payload) => {
  const recipients = await pruneConversationRoom(io, conversationId);
  io.to(conversationRoom(conversationId)).emit(eventName, { ...payload, conversationId });
  return recipients;
};

const publishInternal = async (io, event) => {
  const { scope, event: name, payload } = event;
  if (scope === 'conversation' && positiveId(event.conversationId) && conversationEventNames.has(name) && payload && typeof payload === 'object') {
    const conversationId = Number(event.conversationId);
    const recipients = await broadcastConversation(io, conversationId, name, payload);
    if (name === 'chat:message' && payload.message) {
      const senderId = Number(payload.senderId || payload.message.sender || 0);
      const rooms = recipients.filter((id) => id !== senderId).map(userRoom);
      if (rooms.length) io.to(rooms).emit('chat:incoming', { conversationId, message: payload.message });
    }
    return;
  }
  if (scope === 'user' && positiveId(event.userId) && userEventNames.has(name) && payload && typeof payload === 'object') {
    io.to(userRoom(Number(event.userId))).emit(name, payload);
    return;
  }
  if (scope === 'feed' && feedEventNames.has(name) && payload && typeof payload === 'object') {
    io.to('feed').emit(name, payload);
    return;
  }
  if (scope === 'presence' && name === 'presence:privacy' && positiveId(payload?.userId) && typeof payload.visible === 'boolean') {
    const userId = Number(payload.userId);
    presenceVisibility.set(userId, payload.visible);
    if (payload.visible) await broadcastPresence(io, userId, (onlineUsers.get(userId) || 0) > 0);
    else {
      const contacts = await contactIds(userId);
      contacts.forEach((contactId) => io.to(userRoom(contactId)).emit('presence:update', { userId, visible: false, online: false, lastSeen: null }));
    }
    return;
  }
  if (scope === 'presence' && name === 'presence:logout' && positiveId(payload?.userId)) {
    const sockets = await io.in(userRoom(Number(payload.userId))).fetchSockets();
    await Promise.all(sockets.map((socket) => socket.disconnect(true)));
    return;
  }
  throw new Error('unsupported event');
};

const httpServer = createServer((request, response) => {
  const url = new URL(request.url || '/', 'http://localhost');
  if (url.pathname.startsWith('/socket.io')) return;
  if (request.method === 'GET' && url.pathname === '/health') {
    pool.query('SELECT 1').then(() => sendJson(response, 200, { ok: true, service: 'secretme-realtime' }))
      .catch(() => sendJson(response, 503, { ok: false, service: 'secretme-realtime' }));
    return;
  }
  if (request.method !== 'POST' || url.pathname !== '/internal/publish') {
    sendJson(response, 404, { ok: false });
    return;
  }
  const chunks = [];
  let size = 0;
  request.on('data', (chunk) => {
    size += chunk.length;
    if (size > 65536) { request.destroy(); return; }
    chunks.push(chunk);
  });
  request.on('end', async () => {
    if (size > 65536) { sendJson(response, 413, { ok: false }); return; }
    const rawBody = Buffer.concat(chunks).toString('utf8');
    const timestamp = String(request.headers['x-secretme-timestamp'] || '');
    const received = String(request.headers['x-secretme-signature'] || '');
    const time = Number(timestamp);
    if (!Number.isInteger(time) || Math.abs(Math.floor(Date.now() / 1000) - time) > 30) { sendJson(response, 401, { ok: false }); return; }
    const expected = createHmac('sha256', secret).update(`${timestamp}\n${rawBody}`).digest('hex');
    const expectedBytes = Buffer.from(expected, 'utf8');
    const receivedBytes = Buffer.from(received, 'utf8');
    if (expectedBytes.length !== receivedBytes.length || !timingSafeEqual(expectedBytes, receivedBytes)) { sendJson(response, 401, { ok: false }); return; }
    let event;
    try { event = JSON.parse(rawBody); } catch { sendJson(response, 400, { ok: false }); return; }
    try {
      await publishInternal(io, event);
      sendJson(response, 202, { ok: true });
    } catch (error) {
      if (error.message !== 'unsupported event') console.error('[SecretMe Realtime] Échec de diffusion:', error.message);
      sendJson(response, error.message === 'unsupported event' ? 422 : 503, { ok: false });
    }
  });
});

const io = new Server(httpServer, {
  cors: {
    origin(origin, callback) {
      if (!isProduction || !origin || allowedOrigins.has(origin)) callback(null, true);
      else callback(new Error('Origin not allowed'));
    },
    methods: ['GET', 'POST'],
  },
  maxHttpBufferSize: 64 * 1024,
  connectionStateRecovery: { maxDisconnectionDuration: 120000, skipMiddlewares: false },
});

io.use(async (socket, next) => {
  try {
    const { userId } = decodeToken(socket.handshake.auth?.token);
    const user = await activeUser(userId);
    if (!user) throw new Error('invalid credentials');
    socket.data.userId = userId;
    socket.data.displayName = user.nom_affiche || 'Contact';
    socket.data.presenceVisible = Boolean(user.presence_visible);
    next();
  } catch {
    const error = new Error('invalid credentials');
    error.data = { code: 'AUTH_REQUIRED' };
    next(error);
  }
});

io.on('connection', async (socket) => {
  const userId = Number(socket.data.userId);
  socket.join(userRoom(userId));
  socket.join('feed');
  onlineUsers.set(userId, (onlineUsers.get(userId) || 0) + 1);
  presenceVisibility.set(userId, Boolean(socket.data.presenceVisible));
  try {
    if (socket.data.presenceVisible) await broadcastPresence(io, userId, true);
    await sendPresenceSnapshot(io, socket, userId);
  } catch (error) {
    console.error('[SecretMe Realtime] Impossible de charger la présence:', error.message);
  }

  socket.on('conversation:join', async (data, acknowledge) => {
    const conversationId = Number(data?.conversationId || 0);
    if (!positiveId(conversationId) || !await hasMembership(conversationId, userId)) {
      if (positiveId(conversationId)) await socket.leave(conversationRoom(conversationId));
      acknowledge?.({ ok: false, message: 'Cette conversation ne t’est pas accessible.' });
      return;
    }
    await socket.join(conversationRoom(conversationId));
    const activeMembers = await activeConversationMembers(conversationId);
    const activeContacts = activeMembers.filter((id) => id !== userId && (onlineUsers.get(id) || 0) > 0 && presenceVisibility.get(id));
    for (const activeUserId of activeContacts) {
      const user = await activeUser(activeUserId);
      socket.emit('presence:update', { userId: activeUserId, visible: true, online: true, lastSeen: null, name: user?.nom_affiche || 'Contact' });
    }
    acknowledge?.({ ok: true });
  });

  socket.on('conversation:leave', async (data) => {
    const conversationId = Number(data?.conversationId || 0);
    if (positiveId(conversationId)) await socket.leave(conversationRoom(conversationId));
  });

  const setActivity = async (data, active, mode) => {
    const conversationId = Number(data?.conversationId || 0);
    if (!positiveId(conversationId)) return;
    const room = conversationRoom(conversationId);
    if (!socket.rooms.has(room) || !await hasMembership(conversationId, userId)) {
      await socket.leave(room);
      return;
    }
    const key = `${userId}:${conversationId}:${mode}`;
    const now = Date.now();
    if (active && now - (lastTypingAt.get(key) || 0) < 300) return;
    lastTypingAt.set(key, now);
    const eventName = mode === 'typing' ? 'chat:typing' : 'chat:activity';
    io.to(room).except(socket.id).emit(eventName, { conversationId, userId, name: socket.data.displayName, active, mode });
    const existing = typingTimers.get(key);
    if (existing) clearTimeout(existing);
    if (active) {
      typingTimers.set(key, setTimeout(() => {
        typingTimers.delete(key);
        io.to(room).emit(eventName, { conversationId, userId, name: socket.data.displayName, active: false, mode });
      }, mode === 'typing' ? 2400 : 12000));
    }
  };

  socket.on('chat:typing', (data) => { void setActivity(data, Boolean(data?.active), 'typing'); });
  socket.on('chat:activity', (data) => {
    const mode = data?.mode === 'media' ? 'media' : 'file';
    void setActivity(data, Boolean(data?.active), mode);
  });

  socket.on('disconnect', async () => {
    const remaining = Math.max(0, (onlineUsers.get(userId) || 1) - 1);
    if (remaining) { onlineUsers.set(userId, remaining); return; }
    onlineUsers.delete(userId);
    try {
      await pool.execute('UPDATE profils SET derniere_activite_le=UTC_TIMESTAMP() WHERE utilisateur_id=?', [userId]);
      const user = await activeUser(userId);
      if (presenceVisibility.get(userId)) await broadcastPresence(io, userId, false);
      for (const room of socket.rooms) {
        if (!room.startsWith('conversation:')) continue;
        const conversationId = Number(room.slice('conversation:'.length));
        io.to(room).emit('chat:typing', { conversationId, userId, name: socket.data.displayName, active: false, mode: 'typing' });
        io.to(room).emit('chat:activity', { conversationId, userId, name: socket.data.displayName, active: false, mode: 'media' });
      }
      presenceVisibility.set(userId, Boolean(user?.presence_visible));
    } catch (error) {
      console.error('[SecretMe Realtime] Impossible d’enregistrer la déconnexion:', error.message);
    }
  });
});

const port = Number(process.env.REALTIME_PORT || 3001);
const host = process.env.REALTIME_HOST || (isProduction ? '127.0.0.1' : '0.0.0.0');
httpServer.listen(port, host, () => console.log(`[SecretMe Realtime] Écoute sur ${host}:${port}`));

const shutdown = async () => {
  io.close();
  await pool.end();
  process.exit(0);
};
process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
