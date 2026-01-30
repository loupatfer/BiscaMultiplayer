<script setup>
import { ref, inject, onMounted, onUnmounted } from 'vue'
import { useAPIStore } from '@/stores/api'

const socket = inject('socket')
const apiStore = useAPIStore()


const message = ref('')
const received = ref('')
const connected = ref(!!(socket && socket.connected))

function sendEcho() {
  if (!socket) return
  if (!message.value) return
  socket.emit('echo', message.value)
  message.value = ''
}

function onEcho(payload) {
  received.value = payload
}

function onConnect() {
  connected.value = true
}

function onDisconnect() {
  connected.value = false
}

onMounted(() => {
  if (!socket) return
  socket.on('echo', onEcho)
  socket.on('connect', onConnect)
  socket.on('disconnect', onDisconnect)
  apiStore.getMetadata()

})

onUnmounted(() => {
  if (!socket) return
  socket.off('echo', onEcho)
  socket.off('connect', onConnect)
  socket.off('disconnect', onDisconnect)
})
</script>

<template>
  <div class="about-page max-w-xl mx-auto mt-8 p-6 bg-white shadow rounded-lg">
    <h2 class="text-2xl font-semibold mb-4">About Page</h2>

    <div class="mb-4">
      <label for="message" class="block text-sm font-medium text-gray-700 mb-2">Message:</label>
      <div class="flex gap-2">
        <input
          id="message"
          v-model="message"
          placeholder="Type a message"
          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-200"
          @keyup.enter="sendEcho"
        />
        <button
          @click="sendEcho"
          class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 disabled:opacity-50"
          :disabled="!message"
        >
          Send
        </button>
      </div>
    </div>

    <p class="mb-4">
      <strong>Connection:</strong>
      <span
        v-if="connected"
        class="ml-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800"
        >Connected</span
      >
      <span
        v-else
        class="ml-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800"
        >Disconnected</span
      >
    </p>

    <div>
      <strong>Received:</strong>
      <p class="mt-2 p-3 bg-gray-50 border border-gray-200 rounded-md min-h-[3rem]">
        {{ received }}
      </p>
    </div>
  </div>
  <div class="about-page max-w-xl mx-auto mt-8 p-6 bg-white shadow rounded-lg">
    <h3 class="text-lg font-medium mb-2">About This Application</h3>
    <p class="text-gray-700">
    <span v-if="apiStore.metadata">
      <strong>Name:</strong> {{ apiStore.metadata.name }} <br>
      <strong>Version:</strong> {{ apiStore.metadata.version }}
    </span>

    <span v-else>
      Loading application metadata...
    </span>
  </p>
  </div>
</template>
