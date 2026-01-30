import { createServer } from "http";
import { Server } from "socket.io";
import { handleConnectionEvents } from "./events/connection.js";

export let server = null;

export const serverStart = (port) => {
  console.log("Socket.io server starting on port " + port + "...");

  const httpServer = createServer();
  const io = new Server(httpServer, {
    cors: {
      origin: "*",
      methods: ["GET", "POST"],
    },
    pingTimeout: 60000,
    pingInterval: 25000,
  });

  // Store io globally for access in event handlers
  global.io = io;

  io.on("connection", (socket) => {
    handleConnectionEvents(io, socket);
  });

  httpServer.listen(port);

  server = { io, httpServer };
  return server;
};
