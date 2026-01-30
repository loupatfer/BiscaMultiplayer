<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Field, FieldLabel, FieldDescription } from '@/components/ui/field'
import { useAuthStore } from '@/stores/auth'
import { useAPIStore } from '@/stores/api'
import {
  User,
  ArrowLeft,
  Camera,
  Mail,
  AtSign,
  KeyRound,
  Trash2,
  AlertTriangle,
  Coins,
  ShieldCheck
} from 'lucide-vue-next'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const authStore = useAuthStore()
const apiStore = useAPIStore()

// User data
const user = computed(() => authStore.currentUser)
const isAdmin = computed(() => authStore.currentUser?.type === 'A')
const userCoins = computed(() => user.value?.coins ?? user.value?.coins_balance ?? 0)
const userName = computed(() => user.value?.name ?? 'User')
const userNickname = computed(() => user.value?.nickname ?? userName.value)
const userEmail = computed(() => user.value?.email ?? '')
const userAvatar = computed(() => user.value?.photo_url ?? null)
const userInitials = computed(() => {
  const name = userName.value
  if (!name) return 'U'
  const parts = name.split(' ')
  if (parts.length >= 2) {
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
  }
  return name.substring(0, 2).toUpperCase()
})

// Form states
const isEditingProfile = ref(false)
const isEditingPassword = ref(false)
const isDeleting = ref(false)
const isLoading = ref(false)

// Profile form
const profileForm = ref({
  name: '',
  email: '',
  nickname: '',
  photo: null,
})
const profileErrors = ref({})
const photoPreview = ref(null)

// Password form
const passwordForm = ref({
  current_password: '',
  password: '',
  password_confirmation: '',
})
const passwordErrors = ref({})

// Delete form
const deleteConfirmation = ref('')
const deleteError = ref('')

onMounted(() => {
  resetProfileForm()
})

const resetProfileForm = () => {
  profileForm.value = {
    name: userName.value,
    email: userEmail.value,
    nickname: userNickname.value,
    photo: null,
  }
  photoPreview.value = null
  profileErrors.value = {}
}

const resetPasswordForm = () => {
  passwordForm.value = {
    current_password: '',
    password: '',
    password_confirmation: '',
  }
  passwordErrors.value = {}
}

const handlePhotoChange = (event) => {
  const file = event.target.files[0]
  if (file) {
    profileForm.value.photo = file
    photoPreview.value = URL.createObjectURL(file)
  }
}

const startEditingProfile = () => {
  resetProfileForm()
  isEditingProfile.value = true
}

const cancelEditingProfile = () => {
  resetProfileForm()
  isEditingProfile.value = false
}

const startEditingPassword = () => {
  resetPasswordForm()
  isEditingPassword.value = true
}

const cancelEditingPassword = () => {
  resetPasswordForm()
  isEditingPassword.value = false
}

const startDeleting = () => {
  deleteConfirmation.value = ''
  deleteError.value = ''
  isDeleting.value = true
}

const cancelDeleting = () => {
  deleteConfirmation.value = ''
  deleteError.value = ''
  isDeleting.value = false
}

const validateProfileForm = () => {
  profileErrors.value = {}
  if (!profileForm.value.name?.trim()) profileErrors.value.name = 'Name is required'
  if (!profileForm.value.email?.trim()) {
    profileErrors.value.email = 'Email is required'
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(profileForm.value.email)) {
    profileErrors.value.email = 'Invalid email'
  }
  if (!profileForm.value.nickname?.trim()) {
    profileErrors.value.nickname = 'Nickname is required'
  } else if (profileForm.value.nickname.length > 20) {
    profileErrors.value.nickname = 'Nickname must be at most 20 characters'
  }
  return Object.keys(profileErrors.value).length === 0
}

const validatePasswordForm = () => {
  passwordErrors.value = {}
  if (!passwordForm.value.current_password) passwordErrors.value.current_password = 'Current password is required'
  if (!passwordForm.value.password) {
    passwordErrors.value.password = 'New password is required'
  } else if (passwordForm.value.password.length < 8) {
    passwordErrors.value.password = 'Password must be at least 8 characters'
  }
  if (passwordForm.value.password !== passwordForm.value.password_confirmation) {
    passwordErrors.value.password_confirmation = 'Passwords do not match'
  }
  return Object.keys(passwordErrors.value).length === 0
}

const saveProfile = async () => {
  if (!validateProfileForm()) return
  isLoading.value = true
  try {
    const formData = new FormData()
    formData.append('name', profileForm.value.name)
    formData.append('email', profileForm.value.email)
    formData.append('nickname', profileForm.value.nickname)
    if (profileForm.value.photo) {
      formData.append('photo_avatar', profileForm.value.photo)
    }
    await apiStore.updateProfile(formData)
    await authStore.refreshUser()
    toast.success('Profile updated successfully!')
    isEditingProfile.value = false
  } catch (error) {
    if (error.response?.data?.errors) {
      profileErrors.value = {}
      for (const key in error.response.data.errors) {
        profileErrors.value[key] = error.response.data.errors[key][0]
      }
    } else {
      toast.error(error.response?.data?.message || 'Failed to update profile')
    }
  } finally {
    isLoading.value = false
  }
}

const savePassword = async () => {
  if (!validatePasswordForm()) return
  isLoading.value = true
  try {
    await apiStore.updatePassword(passwordForm.value)
    toast.success('Password updated successfully!')
    isEditingPassword.value = false
    resetPasswordForm()
  } catch (error) {
    if (error.response?.data?.errors) {
      passwordErrors.value = {}
      for (const key in error.response.data.errors) {
        passwordErrors.value[key] = error.response.data.errors[key][0]
      }
    } else {
      toast.error(error.response?.data?.message || 'Failed to update password')
    }
  } finally {
    isLoading.value = false
  }
}

const deleteAccount = async () => {
  if (deleteConfirmation.value !== userNickname.value) {
    deleteError.value = `Please type "${userNickname.value}" to confirm`
    return
  }
  isLoading.value = true
  try {
    await apiStore.deleteAccount({ confirmation: deleteConfirmation.value })
    toast.success('Account deleted successfully')
    authStore.currentUser = undefined
    router.push('/landing')
  } catch (error) {
    deleteError.value = error.response?.data?.message || 'Failed to delete account'
    toast.error(deleteError.value)
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <div :class="cn('min-h-screen flex flex-col bg-background', props.class)">

    <main class="flex-1 container px-4 py-8 md:py-12 mx-auto">
      <div class="max-w-2xl mx-auto space-y-6">

        <div class="flex items-center gap-4 mb-2">
          <Button variant="ghost" size="icon" @click="router.push('/dashboard')" class="cursor-pointer">
            <ArrowLeft class="h-5 w-5" />
          </Button>
          <h1 class="text-3xl font-bold tracking-tighter">My Profile</h1>
        </div>

        <Card>
          <CardHeader>
            <div class="flex items-center justify-between">
              <div>
                <CardTitle>Profile Information</CardTitle>
                <CardDescription>Update your account details</CardDescription>
              </div>
              <Button v-if="!isEditingProfile" variant="outline" @click="startEditingProfile" class="cursor-pointer">
                Edit
              </Button>
            </div>
          </CardHeader>
          <CardContent>
            <div v-if="!isEditingProfile" class="space-y-6">
              <div class="flex items-center gap-4">
                <div v-if="userAvatar" class="w-20 h-20 rounded-full overflow-hidden ring-4 ring-border">
                  <img :src="userAvatar" :alt="userName" class="w-full h-full object-cover" />
                </div>
                <div v-else class="w-20 h-20 rounded-full bg-primary text-primary-foreground flex items-center justify-center text-2xl font-medium ring-4 ring-border">
                  {{ userInitials }}
                </div>
                <div>
                  <p class="font-semibold text-lg">{{ userName }}</p>
                  <p class="text-muted-foreground">@{{ userNickname }}</p>
                </div>
              </div>

              <div class="grid gap-4">
                <div class="flex items-center gap-3">
                  <User class="h-5 w-5 text-muted-foreground" />
                  <div>
                    <p class="text-sm text-muted-foreground">Full Name</p>
                    <p class="font-medium">{{ userName }}</p>
                  </div>
                </div>
                <div class="flex items-center gap-3">
                  <Mail class="h-5 w-5 text-muted-foreground" />
                  <div>
                    <p class="text-sm text-muted-foreground">Email</p>
                    <p class="font-medium">{{ userEmail }}</p>
                  </div>
                </div>
                <div class="flex items-center gap-3">
                  <AtSign class="h-5 w-5 text-muted-foreground" />
                  <div>
                    <p class="text-sm text-muted-foreground">Nickname</p>
                    <p class="font-medium">{{ userNickname }}</p>
                  </div>
                </div>
                <div v-if="!isAdmin" class="flex items-center gap-3">
                  <Coins class="h-5 w-5 text-yellow-500" />
                  <div>
                    <p class="text-sm text-muted-foreground">Coins Balance</p>
                    <p class="font-medium">{{ userCoins }} coins</p>
                  </div>
                </div>
              </div>
            </div>

            <form v-else @submit.prevent="saveProfile" class="space-y-4">
              <div class="flex items-center gap-4">
                <div class="relative">
                  <div v-if="photoPreview || userAvatar" class="w-20 h-20 rounded-full overflow-hidden ring-4 ring-border">
                    <img :src="photoPreview || userAvatar" alt="Avatar" class="w-full h-full object-cover" />
                  </div>
                  <div v-else class="w-20 h-20 rounded-full bg-primary text-primary-foreground flex items-center justify-center text-2xl font-medium ring-4 ring-border">
                    {{ userInitials }}
                  </div>
                  <label class="absolute bottom-0 right-0 w-8 h-8 bg-primary text-primary-foreground rounded-full flex items-center justify-center cursor-pointer hover:bg-primary/90 transition-colors">
                    <Camera class="h-4 w-4" />
                    <input type="file" accept="image/*" class="hidden" @change="handlePhotoChange" />
                  </label>
                </div>
                <p class="text-sm text-muted-foreground">Click the camera icon to upload a new photo</p>
              </div>

              <Field>
                <FieldLabel for="name">Full Name</FieldLabel>
                <Input id="name" v-model="profileForm.name" :class="{ 'border-red-500': profileErrors.name }" />
                <FieldDescription v-if="profileErrors.name" class="text-red-500">{{ profileErrors.name }}</FieldDescription>
              </Field>

              <Field>
                <FieldLabel for="email">Email</FieldLabel>
                <Input id="email" type="email" v-model="profileForm.email" :class="{ 'border-red-500': profileErrors.email }" />
                <FieldDescription v-if="profileErrors.email" class="text-red-500">{{ profileErrors.email }}</FieldDescription>
              </Field>

              <Field>
                <FieldLabel for="nickname">Nickname</FieldLabel>
                <Input id="nickname" v-model="profileForm.nickname" :class="{ 'border-red-500': profileErrors.nickname }" />
                <FieldDescription v-if="profileErrors.nickname" class="text-red-500">{{ profileErrors.nickname }}</FieldDescription>
              </Field>

              <div class="flex gap-3 pt-2">
                <Button type="submit" :disabled="isLoading" class="cursor-pointer">
                  {{ isLoading ? 'Saving...' : 'Save Changes' }}
                </Button>
                <Button type="button" variant="outline" @click="cancelEditingProfile" class="cursor-pointer">
                  Cancel
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <div class="flex items-center justify-between">
              <div>
                <CardTitle class="flex items-center gap-2">
                  <KeyRound class="h-5 w-5" /> Password
                </CardTitle>
                <CardDescription>Change your password</CardDescription>
              </div>
              <Button v-if="!isEditingPassword" variant="outline" @click="startEditingPassword" class="cursor-pointer">
                Change
              </Button>
            </div>
          </CardHeader>
          <CardContent v-if="isEditingPassword">
            <form @submit.prevent="savePassword" class="space-y-4">
              <Field>
                <FieldLabel for="current_password">Current Password</FieldLabel>
                <Input id="current_password" type="password" v-model="passwordForm.current_password" :class="{ 'border-red-500': passwordErrors.current_password }" />
                <FieldDescription v-if="passwordErrors.current_password" class="text-red-500">{{ passwordErrors.current_password }}</FieldDescription>
              </Field>

              <Field>
                <FieldLabel for="new_password">New Password</FieldLabel>
                <Input id="new_password" type="password" v-model="passwordForm.password" :class="{ 'border-red-500': passwordErrors.password }" />
                <FieldDescription v-if="passwordErrors.password" class="text-red-500">{{ passwordErrors.password }}</FieldDescription>
                <FieldDescription v-else>Must be at least 8 characters</FieldDescription>
              </Field>

              <Field>
                <FieldLabel for="confirm_password">Confirm New Password</FieldLabel>
                <Input id="confirm_password" type="password" v-model="passwordForm.password_confirmation" :class="{ 'border-red-500': passwordErrors.password_confirmation }" />
                <FieldDescription v-if="passwordErrors.password_confirmation" class="text-red-500">{{ passwordErrors.password_confirmation }}</FieldDescription>
              </Field>

              <div class="flex gap-3 pt-2">
                <Button type="submit" :disabled="isLoading" class="cursor-pointer">
                  {{ isLoading ? 'Updating...' : 'Update Password' }}
                </Button>
                <Button type="button" variant="outline" @click="cancelEditingPassword" class="cursor-pointer">
                  Cancel
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>

        <Card v-if="!isAdmin" class="border-destructive/50">
          <CardHeader>
            <CardTitle class="flex items-center gap-2 text-destructive">
              <AlertTriangle class="h-5 w-5" /> Danger Zone
            </CardTitle>
            <CardDescription>Irreversible actions</CardDescription>
          </CardHeader>
          <CardContent>
            <div v-if="!isDeleting" class="flex items-center justify-between">
              <div>
                <p class="font-medium">Delete Account</p>
                <p class="text-sm text-muted-foreground">
                  Permanently delete your account and forfeit all {{ userCoins }} coins
                </p>
              </div>
              <Button variant="destructive" @click="startDeleting" class="cursor-pointer">
                <Trash2 class="h-4 w-4 mr-2" /> Delete
              </Button>
            </div>

            <div v-else class="space-y-4">
              <div class="p-4 bg-destructive/10 rounded-lg border border-destructive/20">
                <p class="font-medium text-destructive">Are you absolutely sure?</p>
                <p class="text-sm text-muted-foreground mt-1">
                  This action cannot be undone. This will permanently delete your account and
                  <strong>forfeit all {{ userCoins }} coins</strong> associated with it.
                </p>
              </div>

              <Field>
                <FieldLabel>Type <strong class="text-destructive">{{ userNickname }}</strong> to confirm</FieldLabel>
                <Input v-model="deleteConfirmation" :placeholder="userNickname" :class="{ 'border-red-500': deleteError }" />
                <FieldDescription v-if="deleteError" class="text-red-500">{{ deleteError }}</FieldDescription>
              </Field>

              <div class="flex gap-3">
                <Button variant="destructive" :disabled="isLoading || deleteConfirmation !== userNickname" @click="deleteAccount" class="cursor-pointer">
                  <Trash2 class="h-4 w-4 mr-2" /> {{ isLoading ? 'Deleting...' : 'Delete My Account' }}
                </Button>
                <Button variant="outline" @click="cancelDeleting" class="cursor-pointer"> Cancel </Button>
              </div>
            </div>
          </CardContent>
        </Card>
        <div v-else class="p-4 bg-blue-50 border border-blue-200 rounded-lg flex items-start gap-3">
          <ShieldCheck class="h-5 w-5 text-blue-600 mt-0.5" />
          <div class="text-sm text-blue-800">
            <p class="font-bold">Account Protected</p>
            <p>Administrator accounts are protected. Self-deletion is disabled for security reasons.</p>
          </div>
        </div>
      </div>
    </main>
  </div>
</template>
