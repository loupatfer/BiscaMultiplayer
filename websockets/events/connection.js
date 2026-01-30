/**
 * Connection Event Handler
 * Following professor's pattern - FIXED: register game handlers on connection, not join
 * Updated for async Redis operations
 */

import { addUser, removeUser, getUserCount } from "../state/connection.js";
import { handleGameEvents } from "./game.js";
import { handleMatchEvents } from "./match.js";

export const handleConnectionEvents = (io, socket) => {
  console.log("New connection:", socket.id);

  // CRITICAL FIX: Register game events immediately on connection
  // NOT inside join - this was causing getUser() to return null
  handleGameEvents(io, socket);
  handleMatchEvents(io, socket);

  // Handle user joining (after login on frontend)
  socket.on("join", async (user) => {
    await addUser(socket, user);
    console.log(`[Connection] User ${user.name} has joined the server`);
    console.log(`[Connection] ${getUserCount()} users online`);

    io.emit("player-joined", {
      socketID: socket.id,
      userID: user.id,
      userName: user.name,
    });
  });

  // Handle user leaving (logout)
  socket.on("leave", async () => {
    const user = await removeUser(socket.id);
    if (user?.name) {
      console.log(`[Connection] User ${user.name} has left the server`);
      console.log(`[Connection] ${getUserCount()} users online`);
    }
  });

  // Handle disconnection
  socket.on("disconnect", async (reason) => {
    console.log("Connection Lost:", socket.id, reason);
    await removeUser(socket.id);
    console.log(`[Connection] ${getUserCount()} users online`);
  });

  // Echo for testing
  socket.on("echo", (msg) => {
    socket.emit("echo", msg);
  });

  // Dynamic room management
  socket.on("join-room", (room) => {
    if (room && typeof room === "string" && room.startsWith("game-")) {
      socket.join(room);
      console.log(`[Connection] Socket ${socket.id} joined room ${room}`);
    }
  });

  socket.on("leave-room", (room) => {
    if (room && typeof room === "string") {
      socket.leave(room);
      console.log(`[Connection] Socket ${socket.id} left room ${room}`);
    }
  });
};
