import { createRouter, createWebHistory } from 'vue-router'
import AboutPage from '../pages/about/AboutPage.vue'
import LoginPage from '../pages/auth/login/LoginPage.vue'
import ProfilePage from '../pages/about/ProfilePage.vue'
import RegisterPage from '../pages/auth/register/RegisterPage.vue'
import LandingPage from '../pages/LandingPage.vue'
import GuestGamePage from '../pages/GuestGamePage.vue'
import GuestMatchPage from '../pages/GuestMatchPage.vue'
import DashboardPage from '../pages/DashboardPage.vue'
import TransactionsPage from '../pages/TransactionsPage.vue'
import GamePage from '../pages/GamePage.vue'
import MultiplayerLobby from '../pages/MultiplayerLobby.vue'
import MultiplayerGame from '../pages/MultiplayerGame.vue'
import MatchGame from '../pages/MatchGame.vue'
import AuthMatchPage from '../pages/AuthMatchPage.vue'
import AdminDashboardPage from '../pages/AdminDashboardPage.vue'
import AdminCreatePage from '../pages/AdminCreatePage.vue'
import DailyRewardPage from '../pages/DailyRewardPage.vue'
import LeaderboardPage from '../pages/LeaderboardPage.vue'
import HistoryPage from '../pages/HistoryPage.vue'
import AdminHistoryPage from '../pages/AdminHistoryPage.vue'
import AdminTransactionsPage from '../pages/AdminTransactionsPage.vue'
import StatisticsPage from '../pages/StatisticsPage.vue'

import { useAuthStore } from '../stores/auth.js'

const routes = [
  { path: '/', redirect: '/landing' },
  {
    path: '/login',
    name: 'Login',
    component: LoginPage,
    meta: { hideNavbar: true, guestOnly: true },
  },
  {
    path: '/about',
    name: 'About',
    component: AboutPage,
    meta: { hideNavbar: false },
  },
  {
    path: '/profile',
    name: 'Profile',
    component: ProfilePage,
    meta: { requiresAuth: true, hideNavbar: false },
  },
  {
    path: '/register',
    name: 'Register',
    component: RegisterPage,
    meta: { hideNavbar: true, guestOnly: true },
  },
  {
    path: '/landing',
    name: 'Landing',
    component: LandingPage,
    meta: { hideNavbar: true, guestOnly: true },
  },
  {
    path: '/play/:gameId',
    name: 'GuestGame',
    component: GuestGamePage,
    meta: { hideNavbar: true, guestOnly: true },
  },
  {
    path: '/play-match/:matchId',
    name: 'GuestMatch',
    component: GuestMatchPage,
    meta: { hideNavbar: true, guestOnly: true },
  },
  // Public leaderboard (visible to all)
  {
    path: '/leaderboards',
    name: 'Leaderboards',
    component: LeaderboardPage,
    meta: { hideNavbarForGuest: true },
  },

  // --- ROTAS APENAS PARA JOGADORES (Bloqueadas para Admin) ---
  {
    path: '/dashboard',
    name: 'Dashboard',
    component: DashboardPage,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: false },
  },
  {
    path: '/transactions',
    name: 'Transactions',
    component: TransactionsPage,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: true },
  },
  {
    path: '/history',
    name: 'History',
    component: HistoryPage,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: false },
  },
  {
    path: '/game/:gameId',
    name: 'Game',
    component: GamePage,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: true },
  },
  {
    path: '/lobby',
    name: 'Lobby',
    component: MultiplayerLobby,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: true },
  },
  {
    path: '/multiplayer/:gameId',
    name: 'MultiplayerGame',
    component: MultiplayerGame,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: true },
  },
  {
    path: '/match/:matchId',
    name: 'MatchGame',
    component: MatchGame,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: true },
  },
  {
    path: '/match-practice/:matchId',
    name: 'AuthMatch',
    component: AuthMatchPage,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: true },
  },
  {
    path: '/daily-reward',
    name: 'DailyReward',
    component: DailyRewardPage,
    meta: { requiresAuth: true, playerOnly: true, hideNavbar: false },
  },

  // --- ROTAS APENAS PARA ADMINS ---
  {
    path: '/admin',
    name: 'AdminDashboard',
    component: AdminDashboardPage,
    meta: { requiresAuth: true, requiresAdmin: true, hideNavbar: false },
  },
  {
    path: '/admin/create',
    name: 'AdminCreate',
    component: AdminCreatePage,
    meta: { requiresAuth: true, requiresAdmin: true, hideNavbar: false },
  },
  {
    path: '/statistics',
    name: 'AdminStatistics',
    component: StatisticsPage,
    meta: { requiresAuth: true, requiresAdmin: true, hideNavbar: false },
  },
  {
    path: '/admin/history',
    name: 'AdminHistory',
    component: AdminHistoryPage,
    meta: { requiresAuth: true, requiresAdmin: true, hideNavbar: false },
  },
  {
    path: '/admin/transactions',
    name: 'admin-transactions',
    component: AdminTransactionsPage,
    meta: { requiresAuth: true, requiresAdmin: true, hideNavbar: false },
  },

  // Catch-all 404 route - must be last
  {
    path: '/:pathMatch(.*)*',
    name: 'NotFound',
    redirect: '/landing',
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.beforeEach((to, from, next) => {
  const authStore = useAuthStore()
  const authenticated = authStore.isLoggedIn
  const isAdmin = authStore.currentUser?.type === 'A'

  // 1. Requer Autenticação
  if (to.meta.requiresAuth && !authenticated) {
    return next('/login')
  }

  // 2. Bloqueio de Admin em rotas de Jogador
  if (to.meta.playerOnly && isAdmin) {
    return next('/admin')
  }

  // 3. Requer Admin e o user não é admin
  if (to.meta.requiresAdmin && !isAdmin) {
    return next('/dashboard')
  }

  // 4. Guest Only e já está autenticado
  if (to.meta.guestOnly && authenticated) {
    return isAdmin ? next('/admin') : next('/dashboard')
  }

  next()
})

export default router
