/**
 * Connection State - tracks logged-in users by socket ID
 * Uses Redis for persistence across server restarts
 */

import redis, {
  setJSON,
  getJSON,
  deleteKey,
  getAllKeys,
} from "../services/redis.js";

// In-memory cache for fast lookups
const usersCache = new Map();

// Redis key prefix
const USER_PREFIX = "user:";
const USERS_SET_KEY = "users:online";

export const addUser = async (socket, user) => {
  const userData = { ...user, socketID: socket.id };
  usersCache.set(socket.id, userData);
  await setJSON(`${USER_PREFIX}${socket.id}`, userData, 3600); // 1 hour TTL
  await redis.sadd(USERS_SET_KEY, socket.id);
};

export const removeUser = async (socketID) => {
  const user = usersCache.get(socketID);
  usersCache.delete(socketID);
  await deleteKey(`${USER_PREFIX}${socketID}`);
  await redis.srem(USERS_SET_KEY, socketID);
  return user || {};
};

export const getUser = (socketID) => {
  // Use cache for fast synchronous lookups during game events
  return usersCache.get(socketID);
};

export const getUserAsync = async (socketID) => {
  // Try cache first
  let user = usersCache.get(socketID);
  if (user) return user;

  // Try Redis
  user = await getJSON(`${USER_PREFIX}${socketID}`);
  if (user) {
    usersCache.set(socketID, user);
  }
  return user;
};

export const getUserByID = (userID) => {
  for (let [socketID, user] of usersCache.entries()) {
    if (user.id == userID) {
      return {
        user,
        socketID,
      };
    }
  }
  return null;
};

export const getUserCount = () => {
  return usersCache.size;
};

// Async version for getting count from Redis
export const getUserCountAsync = async () => {
  return redis.scard(USERS_SET_KEY);
};
