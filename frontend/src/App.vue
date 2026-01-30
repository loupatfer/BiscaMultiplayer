<script setup>
import { onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Toaster } from 'vue-sonner'
import { useAuthStore } from '@/stores/auth'
import { useSocketStore } from '@/stores/socket'
import AppNavbar from '@/components/AppNavbar.vue'

const authStore = useAuthStore()
const socketStore = useSocketStore()
const route = useRoute()
const router = useRouter()

onMounted(async () => {
  socketStore.initialize()

  if (authStore.isLoggedIn) {
    socketStore.connect()

    try {
      await authStore.refreshUser()
    } catch {
      console.error('Session expired. Redirecting to login.')

      authStore.clearUser()
      router.push('/login')
    }
  }
})

watch(
  () => authStore.isLoggedIn,
  (isLoggedIn, wasLoggedIn) => {
    if (isLoggedIn && !wasLoggedIn) {
      socketStore.connect()
    }
  },
)
</script>

<template>
  <div id="app" class="min-h-screen flex flex-col">
    <AppNavbar
      v-if="!route.meta.hideNavbar && !(route.meta.hideNavbarForGuest && !authStore.isLoggedIn)"
    />

    <main class="flex-1">
      <router-view />
    </main>

    <Toaster rich-colors position="top-right" />
  </div>
</template>
