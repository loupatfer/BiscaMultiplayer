<div align="center">

# Bisca Online

### Real-Time Multiplayer Card Game Platform

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com/)
[![Vue.js](https://img.shields.io/badge/Vue-3.5-4FC08D?style=for-the-badge&logo=vuedotjs&logoColor=white)](https://vuejs.org/)
[![Socket.io](https://img.shields.io/badge/Socket.io-4.8-010101?style=for-the-badge&logo=socketdotio&logoColor=white)](https://socket.io/)
[![Redis](https://img.shields.io/badge/Redis-7-DC382D?style=for-the-badge&logo=redis&logoColor=white)](https://redis.io/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind-4.1-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)](https://tailwindcss.com/)
[![Kubernetes](https://img.shields.io/badge/Kubernetes-Ready-326CE5?style=for-the-badge&logo=kubernetes&logoColor=white)](https://kubernetes.io/)
[![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?style=for-the-badge&logo=docker&logoColor=white)](https://docs.docker.com/compose/)

**A production-ready, horizontally-scalable multiplayer card game featuring real-time WebSocket communication, distributed state management with Redis, and Kubernetes-native deployment.**

</div>

---

## Project Highlights

> **Built to demonstrate proficiency in distributed systems, real-time communication, state synchronization, and cloud-native architecture.**

| Metric                    | Value                       |
| ------------------------- | --------------------------- |
| **Frontend Components**   | 64+ reusable Vue components |
| **REST API Endpoints**    | 50+ endpoints               |
| **WebSocket Events**      | 25+ real-time events        |
| **Database Models**       | 7 Eloquent models           |
| **Game Engine Functions** | 15+ game logic functions    |
| **Kubernetes Manifests**  | 6 deployment configs        |

---

## Key Features

### Real-Time Multiplayer Game Engine

- **Bisca Card Game** — Traditional Portuguese trick-taking card game with complete rule implementation
- **Fisher-Yates Shuffle** — Cryptographically fair card distribution algorithm
- **Trick Resolution Engine** — Trump suit mechanics, must-follow-suit rules, point calculation
- **Marks System** — Risca (1 mark), Capote (2 marks), Bandeira (4 marks) scoring

### Distributed State Management

- **Redis Persistence** — Game state survives server crashes with automatic recovery
- **Dual-Layer Caching** — In-memory cache for sub-millisecond reads, Redis for durability
- **Turn Timeout System** — Automatic forfeit detection with configurable timeouts
- **Crash Recovery Demo** — Built-in crash/recover functionality to demonstrate Redis resilience

### Multiplayer Matchmaking

- **Game Lobby** — Real-time lobby with available games and matches
- **Match System** — Best-of-N tournament format with progressive stakes
- **Stake-Based Wagering** — Configurable coin stakes with proportional winnings
- **Bot Opponent** — AI-powered single-player mode for practice

### Virtual Economy

- **Coin System** — In-game currency for stakes and rewards
- **Daily Rewards** — Engagement-based reward mechanics with bonus multipliers
- **Transaction Logging** — Complete audit trail for all coin movements
- **Admin Controls** — Economy management and user balance adjustments

### Analytics Dashboard

- **Admin Statistics** — Real-time platform metrics and user analytics
- **Game History** — Complete game and match history with replay data
- **Leaderboards** — Ranked player standings based on wins and coins
- **Transaction Reports** — Financial reporting for coin economy

---

## Architecture

```mermaid
graph TB
    subgraph Client["Frontend (Vue 3 + Vite)"]
        UI[Vue Components]
        Pinia[Pinia Stores]
        SocketClient[Socket.io Client]
    end

    subgraph Gateway["Load Balancer"]
        Ingress[Kubernetes Ingress]
    end

    subgraph Backend["Laravel API"]
        REST[REST Controllers]
        Sanctum[Sanctum Auth]
        Eloquent[Eloquent ORM]
        BiscaEngine[Bisca Engine]
    end

    subgraph Realtime["WebSocket Server (Node.js)"]
        SocketIO[Socket.io Server]
        GameState[Game State Manager]
        MatchState[Match State Manager]
    end

    subgraph Data["Data Layer"]
        MySQL[(MySQL)]
        Redis[(Redis)]
    end

    UI --> SocketClient
    SocketClient --> Ingress
    UI --> Pinia
    Pinia --> REST
    REST --> Ingress
    Ingress --> REST
    Ingress --> SocketIO
    REST --> Sanctum
    Sanctum --> Eloquent
    Eloquent --> MySQL
    SocketIO --> GameState
    GameState --> Redis
    SocketIO --> MatchState
    MatchState --> Redis
    GameState --> REST
```

### Service Architecture Patterns

| Pattern                | Implementation                                     |
| ---------------------- | -------------------------------------------------- |
| **Microservices**      | Separate API, WebSocket, and Frontend services     |
| **Event-Driven**       | Socket.io bidirectional real-time events           |
| **State Machine**      | Game state transitions (pending → playing → ended) |
| **Dual-Layer Cache**   | Memory for speed, Redis for persistence            |
| **Repository Pattern** | Eloquent models with relationship management       |

---

## Tech Stack

### Backend (Laravel API)

| Technology          | Purpose                                            |
| ------------------- | -------------------------------------------------- |
| **PHP 8.2**         | Core language with modern syntax                   |
| **Laravel 12**      | MVC framework with Eloquent ORM                    |
| **Laravel Sanctum** | SPA token-based authentication                     |
| **MySQL 8**         | Relational database for users, games, transactions |
| **Pest PHP**        | Modern testing framework                           |

### Frontend (Vue SPA)

| Technology           | Purpose                               |
| -------------------- | ------------------------------------- |
| **Vue 3.5**          | Composition API with `<script setup>` |
| **Vite 7**           | Next-generation build tooling         |
| **Tailwind CSS 4**   | Utility-first CSS framework           |
| **Pinia 3**          | Type-safe state management            |
| **Socket.io Client** | Real-time WebSocket communication     |
| **Chart.js**         | Interactive data visualization        |
| **Lucide Icons**     | Beautiful icon library                |

### WebSocket Server (Node.js)

| Technology        | Purpose                                           |
| ----------------- | ------------------------------------------------- |
| **Node.js 22**    | JavaScript runtime for I/O-bound operations       |
| **Socket.io 4.8** | Real-time bidirectional event-based communication |
| **ioredis 5**     | High-performance Redis client                     |
| **ES Modules**    | Modern JavaScript module system                   |

### Infrastructure

| Technology     | Purpose                                  |
| -------------- | ---------------------------------------- |
| **Kubernetes** | Container orchestration and scaling      |
| **Docker**     | Containerization with multi-stage builds |
| **Redis 7**    | In-memory state store and pub/sub        |
| **Nginx**      | Reverse proxy and static file serving    |

---

## Quick Start

### Prerequisites

- Docker and Docker Compose
- Node.js >= 20.19.0 (for local development)
- PHP >= 8.2 (for local development)
- Composer (for Laravel dependencies)

### 1. Clone and Configure

```bash
git clone https://github.com/yourusername/bisca-online.git
cd bisca-online

# Configure environment
cp api/.env.example api/.env
cp frontend/.env.example frontend/.env
cp websockets/.env.example websockets/.env
```

### 2. Start with Docker Compose

```bash
cd api
docker-compose up -d
```

This launches:

- **MySQL** on port `3306`
- **Redis** on port `6379`
- **Laravel API** on port `8000`
- **WebSocket Server** on port `3001`

### 3. Start Frontend

```bash
cd frontend
npm install
npm run dev
```

Access the application at **http://localhost:5173**

---

## API Reference

### Authentication

```http
POST /api/auth/login
Content-Type: application/json

{
  "email": "player@example.com",
  "password": "securePassword123"
}
```

**Response:**

```json
{
  "token": "1|abc123...",
  "user": {
    "id": 1,
    "name": "Player One",
    "nickname": "p1",
    "coins": 1000
  }
}
```

### Games

| Method | Endpoint                   | Description             | Auth     |
| ------ | -------------------------- | ----------------------- | -------- |
| `POST` | `/api/games/single-player` | Create solo game vs bot | Required |
| `POST` | `/api/games/guest`         | Create anonymous game   | None     |
| `GET`  | `/api/games/{id}`          | Get game state          | Required |
| `POST` | `/api/games/{id}/play`     | Play a card             | Required |
| `POST` | `/api/games/{id}/continue` | Continue after bot turn | Required |
| `POST` | `/api/games/{id}/finalize` | Finalize completed game | Required |

### Matches (WebSocket Events)

| Event          | Direction       | Description                         |
| -------------- | --------------- | ----------------------------------- |
| `match:create` | Client → Server | Create new match                    |
| `match:join`   | Client → Server | Join existing match                 |
| `match:ready`  | Server → Client | Match ready to start                |
| `game:start`   | Server → Client | Game started, receive initial state |
| `game:play`    | Client → Server | Play a card                         |
| `game:update`  | Server → Client | Game state updated                  |
| `game:end`     | Server → Client | Game ended with results             |

### Admin Statistics

```http
GET /api/admin/statistics
Authorization: Bearer <token>
```

**Response includes:**

- Total users, games, matches, transactions
- Revenue and coin circulation metrics
- Recent activity logs
- Player leaderboards

---

## Game Engine

### Core Logic

```javascript
// Card point values (Bisca rules)
const CARD_POINTS = {
  A: 11,
  7: 10,
  K: 4,
  J: 3,
  Q: 2,
  2: 0,
  3: 0,
  4: 0,
  5: 0,
  6: 0,
};

// Trick resolution with trump logic
export function resolveTrick(card1, card2, trumpSuit) {
  // Same suit - higher strength wins
  if (card1.suit === card2.suit) {
    return getCardStrength(card1) > getCardStrength(card2) ? 1 : 2;
  }
  // Trump beats non-trump
  if (card1.suit === trumpSuit) return 1;
  if (card2.suit === trumpSuit) return 2;
  // Leader wins on suit mismatch
  return 1;
}

// Marks calculation (victory margin)
export function calculateMarks(points) {
  if (points >= 120) return 4; // Bandeira - instant win
  if (points >= 91) return 2; // Capote
  if (points >= 61) return 1; // Risca/Moca
  return 0;
}
```

### State Management Flow

```mermaid
sequenceDiagram
    participant P1 as Player 1
    participant WS as WebSocket Server
    participant Redis as Redis
    participant P2 as Player 2

    P1->>WS: game:create (type: "3")
    WS->>Redis: Save pending game
    WS-->>P1: game:created (gameId)

    P2->>WS: game:join (gameId)
    WS->>Redis: Update game state
    WS->>WS: Deal cards (Fisher-Yates)
    WS-->>P1: game:start (hand, trump)
    WS-->>P2: game:start (hand, trump)

    loop Each Turn
        P1->>WS: game:play (cardId)
        WS->>WS: Validate move
        WS->>Redis: Update state
        WS-->>P1: game:update (state)
        WS-->>P2: game:update (state)
    end

    WS->>WS: Calculate winner
    WS-->>P1: game:end (results)
    WS-->>P2: game:end (results)
```

---

## Project Structure

```
PROJETO_G36/
├── api/                          # Laravel Backend
│   ├── app/
│   │   ├── Http/Controllers/
│   │   │   ├── AuthController.php
│   │   │   ├── GameController.php      # 2000+ LOC
│   │   │   ├── MatchController.php
│   │   │   ├── CoinController.php
│   │   │   ├── LeaderboardController.php
│   │   │   └── StatisticsController.php
│   │   └── Models/
│   │       ├── User.php
│   │       ├── Game.php
│   │       ├── GameMatch.php
│   │       ├── CoinTransaction.php
│   │       └── DailyRewardOption.php
│   ├── Services/
│   │   ├── BiscaEngine.php
│   │   ├── BotPlayer.php
│   │   └── CoinService.php
│   ├── database/migrations/
│   └── routes/api.php
│
├── frontend/                     # Vue 3 Frontend
│   ├── src/
│   │   ├── components/
│   │   │   ├── game/
│   │   │   │   └── PlayingCard.vue
│   │   │   ├── ui/               # 56 shadcn/ui components
│   │   │   └── charts/
│   │   ├── pages/
│   │   │   ├── MultiplayerLobby.vue
│   │   │   ├── MultiplayerGame.vue
│   │   │   ├── MatchGame.vue
│   │   │   ├── DashboardPage.vue
│   │   │   └── AdminDashboardPage.vue
│   │   ├── stores/
│   │   │   ├── socket.js
│   │   │   ├── game.js
│   │   │   └── auth.js
│   │   └── router/
│   └── package.json
│
├── websockets/                   # Node.js WebSocket Server
│   ├── events/
│   │   ├── connection.js
│   │   ├── game.js
│   │   └── match.js
│   ├── state/
│   │   ├── game.js               # Redis persistence
│   │   └── match.js
│   ├── services/
│   │   ├── BiscaEngine.js
│   │   └── redis.js
│   └── server.js
│
├── deployment/                   # Kubernetes & Docker
│   ├── DockerfileLaravel
│   ├── DockerfileVue
│   ├── DockerfileWS
│   ├── kubernetes-ingress.yml
│   ├── kubernetes-laravel.yml
│   ├── kubernetes-mysql.yml
│   ├── kubernetes-redis.yml
│   ├── kubernetes-vue.yml
│   └── kubernetes-ws.yml
│
└── justfile                      # Build automation
```

---

## Kubernetes Deployment

### Architecture

```mermaid
graph LR
    subgraph Ingress
        I[Kubernetes Ingress]
    end

    subgraph Pods
        VUE[Vue Pod]
        API[Laravel Pod]
        WS[WebSocket Pod]
    end

    subgraph StatefulSets
        MySQL[(MySQL)]
        Redis[(Redis)]
    end

    I --> VUE
    I --> API
    I --> WS
    API --> MySQL
    API --> Redis
    WS --> Redis
```

### Deploy Commands

```bash
# Build all containers
just laravel-build
just vue-build
just ws-build

# Push to registry
just laravel-push
just vue-push
just ws-push

# Deploy to cluster
just kubectl-apply

# Monitor
just kubectl-pods
```

### Manifest Example

```yaml
# kubernetes-ws.yml
apiVersion: apps/v1
kind: Deployment
metadata:
  name: websocket-server
spec:
  replicas: 2
  template:
    spec:
      containers:
        - name: ws
          image: registry/dad-group-36/ws:v1.1.0
          ports:
            - containerPort: 3001
          env:
            - name: REDIS_URL
              valueFrom:
                secretKeyRef:
                  name: redis-secret
                  key: url
```

---

## Redis Crash Recovery Demo

The WebSocket server includes a demonstration of Redis persistence:

```javascript
// Simulate server crash - clears memory but Redis persists
export const crashGame = (gameID) => {
  gamesCache.delete(gameID);
  // Redis data remains intact
};

// Recover game from Redis after "crash"
export const recoverFromRedis = async (gameID) => {
  const game = await getJSON(`game:${gameID}`);
  if (game) {
    gamesCache.set(gameID, game);
    return { success: true, game };
  }
};
```

---

## Security Implementation

### Authentication Flow

```mermaid
sequenceDiagram
    participant C as Client
    participant API as Laravel API
    participant S as Sanctum
    participant DB as Database

    C->>API: POST /api/auth/login
    API->>DB: Find user by email
    DB-->>API: User record
    API->>API: Verify password (bcrypt)
    API->>S: Create personal access token
    S-->>API: Token string
    API-->>C: { token, user }

    Note over C,DB: Subsequent Requests

    C->>API: GET /api/user (Bearer token)
    API->>S: Validate token
    S->>DB: Find token record
    S-->>API: Authenticated user
    API-->>C: User data
```

### User Roles

| Role       | Permissions                                           |
| ---------- | ----------------------------------------------------- |
| **Player** | Play games, manage coins, view history                |
| **Admin**  | All player permissions + user management + statistics |

---

## Performance Optimizations

- **Redis Caching** — Sub-millisecond game state reads
- **Connection Pooling** — Managed database connections via Laravel
- **Stateless API** — Horizontal scaling without session affinity
- **Lazy Loading** — Strategic Eloquent relationship loading
- **Event Batching** — Grouped WebSocket emissions for efficiency
- **CDN-Ready** — Static assets optimized for edge caching

---

## Testing

```bash
# Backend tests (Pest)
cd api
php artisan test

# Frontend linting
cd frontend
npm run lint

# API collection
# Import bruno_collection/ into Bruno API client
```

---

## Learning Outcomes

This project demonstrates proficiency in:

- **Distributed Systems** — Multi-service architecture with Redis coordination
- **Real-Time Systems** — WebSocket event handling with state synchronization
- **Full-Stack Development** — Vue 3 frontend + Laravel API + Node.js WebSocket
- **State Management** — Pinia stores + Redis persistence + crash recovery
- **Cloud-Native** — Kubernetes deployment with horizontal scaling
- **Game Development** — Rule engine, fair randomization, turn management
- **API Design** — RESTful principles, authentication, error handling
- **DevOps** — Docker, Kubernetes, CI/CD-ready manifests

---

## License

MIT License.
