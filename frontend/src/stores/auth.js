import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { useAPIStore } from './api'


export const useAuthStore = defineStore('auth', () => {
  const apiStore = useAPIStore()

  const savedUser = localStorage.getItem('user')
  const currentUser = ref(savedUser ? JSON.parse(savedUser) : undefined)

  const isLoggedIn = computed(() => {
    return currentUser.value !== undefined
  })

  const currentUserID = computed(() => {
    return currentUser.value?.id
  })

  const setAndPersistUser = (user) => {
    currentUser.value = user
    if (user) {
      const userData = {
        id: user.id,
        name: user.name,
        type: user.type,
        photo_avatar_filename: user.photo_avatar_filename,
        last_daily_reward_at: user.last_daily_reward_at,
        coins_balance: user.coins_balance
      }
      localStorage.setItem('user', JSON.stringify(userData))
    } else {
      localStorage.removeItem('user')
    }
  }

  const updateUserLocalData = (newData) => {
    if (currentUser.value) {
      const updatedUser = { ...currentUser.value, ...newData }
      setAndPersistUser(updatedUser)
    }
  }

  async function createUserByAdmin(formData) {
    const response = await apiStore.postAdminCreateUser(formData)
    return response.data
  }

  const login = async (credentials) => {
    await apiStore.postLogin(credentials)
    const response = await apiStore.getAuthUser()
    setAndPersistUser(response.data)
    return response.data
  }

  const logout = async () => {
    try {
      await apiStore.postLogout()
    } finally {
      setAndPersistUser(undefined)
      localStorage.removeItem('token')
    }
  }

  const register = async (formData) => {
    await apiStore.postRegister(formData)
    const response = await apiStore.getAuthUser()
    setAndPersistUser(response.data)
    return response.data
  }

  const refreshUser = async () => {
    try {
      const response = await apiStore.getAuthUser()
      setAndPersistUser(response.data)
      return response.data
    } catch {
      clearUser()
      apiStore.token = null
      localStorage.removeItem('token')
    }
  }

  const clearUser = () => {
    setAndPersistUser(undefined)
  }

  return {
    currentUser,
    currentUserID,
    isLoggedIn,
    login,
    logout,
    register,
    refreshUser,
    clearUser,
    createUserByAdmin,
    updateUserLocalData
  }
})
