/**
 * Redis Client - Centralized Redis connection for WebSocket server
 */

import Redis from "ioredis";

const REDIS_URL = process.env.REDIS_URL || "redis://localhost:6379";

const redis = new Redis(REDIS_URL, {
  retryStrategy: (times) => {
    const delay = Math.min(times * 50, 2000);
    return delay;
  },
  maxRetriesPerRequest: 3,
});

redis.on("connect", () => {
  console.log("[Redis] Connected to Redis server");
});

redis.on("error", (err) => {
  console.error("[Redis] Connection error:", err.message);
});

redis.on("close", () => {
  console.log("[Redis] Connection closed");
});

export default redis;

// Helper functions for common operations
export const setJSON = async (key, value, ttlSeconds = null) => {
  const json = JSON.stringify(value);
  if (ttlSeconds) {
    return redis.set(key, json, "EX", ttlSeconds);
  }
  return redis.set(key, json);
};

export const getJSON = async (key) => {
  const data = await redis.get(key);
  return data ? JSON.parse(data) : null;
};

export const deleteKey = async (key) => {
  return redis.del(key);
};

export const getAllKeys = async (pattern) => {
  return redis.keys(pattern);
};
