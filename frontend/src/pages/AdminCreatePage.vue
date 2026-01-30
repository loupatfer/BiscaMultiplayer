<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Field, FieldLabel, FieldGroup, FieldDescription } from '@/components/ui/field'
import { useAuthStore } from '@/stores/auth'
import { Eye, EyeOff} from 'lucide-vue-next'

const router = useRouter()
const authStore = useAuthStore()

const name = ref('')
const email = ref('')
const nickname = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const showPassword = ref(false)
const showConfirmPassword = ref(false)
const photo = ref(null)

const isLoading = ref(false)
const errors = ref({})

const handleFileChange = (event) => {
  const file = event.target.files[0]
  if (file) photo.value = file
}

const handleSubmit = async () => {
  isLoading.value = true
  errors.value = {}

  if (password.value !== passwordConfirmation.value) {
    errors.value.password_confirmation = "Passwords do not match."
    isLoading.value = false
    return
  }

  try {
    const formData = new FormData()
    formData.append('name', name.value)
    formData.append('email', email.value)
    formData.append('nickname', nickname.value)
    formData.append('password', password.value)
    formData.append('password_confirmation', passwordConfirmation.value)
    formData.append('type', 'A')

    if (photo.value) formData.append('photo_url', photo.value)

    await authStore.createUserByAdmin(formData)
    toast.success('Admin created successfully!')
    router.push('/admin')
  } catch (error) {
    if (error.response?.data?.errors) {
      const serverErrors = error.response.data.errors
      for (const key in serverErrors) {
        errors.value[key] = serverErrors[key][0]
      }
    } else {
      toast.error('Error creating admin account.')
    }
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <div class="p-6 max-w-2xl mx-auto">
    <div class="mb-8">
      <h1 class="text-3xl font-bold tracking-tight">Register Administrator</h1>
      <p class="text-muted-foreground">
        Create a new account with administrative privileges.
      </p>
    </div>

    <form @submit.prevent="handleSubmit" class="space-y-6 bg-card p-6 border rounded-lg shadow-sm">
      <FieldGroup class="grid grid-cols-1 md:grid-cols-2 gap-4">

        <Field class="md:col-span-2">
          <FieldLabel>Full Name</FieldLabel>
          <Input
            v-model="name"
            placeholder="New admin's name"
            :class="{ 'border-red-500': errors.name }"
          />
          <p v-if="errors.name" class="text-xs text-red-500 mt-1">{{ errors.name }}</p>
        </Field>

        <Field>
          <FieldLabel>Professional Email</FieldLabel>
          <Input
            v-model="email"
            type="email"
            placeholder="admin@example.com"
            :class="{ 'border-red-500': errors.email }"
          />
          <p v-if="errors.email" class="text-xs text-red-500 mt-1">{{ errors.email }}</p>
        </Field>

        <Field>
          <FieldLabel>Nickname</FieldLabel>
          <Input
            v-model="nickname"
            placeholder="admin.nickname"
            :class="{ 'border-red-500': errors.nickname }"
          />
          <p v-if="errors.nickname" class="text-xs text-red-500 mt-1">{{ errors.nickname }}</p>
        </Field>

        <Field>
          <FieldLabel>Temporary Password</FieldLabel>
          <div class="relative">
            <Input
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              placeholder="••••••••"
              :class="{ 'border-red-500 pr-10': errors.password }"
            />
            <button
              type="button"
              @click="showPassword = !showPassword"
              class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
            >
              <Eye v-if="!showPassword" class="h-4 w-4" />
              <EyeOff v-else class="h-4 w-4" />
            </button>
          </div>
          <p v-if="errors.password" class="text-xs text-red-500 mt-1">{{ errors.password }}</p>
          <FieldDescription class="text-[10px]">
            Min. 8 chars, mixed case (A/a) and numbers.
          </FieldDescription>
        </Field>

        <Field>
          <FieldLabel>Confirm Password</FieldLabel>
          <div class="relative">
            <Input
              v-model="passwordConfirmation"
              :type="showConfirmPassword ? 'text' : 'password'"
              placeholder="••••••••"
              :class="{ 'border-red-500 pr-10': errors.password_confirmation }"
            />
            <button
              type="button"
              @click="showConfirmPassword = !showConfirmPassword"
              class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
            >
              <Eye v-if="!showConfirmPassword" class="h-4 w-4" />
              <EyeOff v-else class="h-4 w-4" />
            </button>
          </div>
          <p v-if="errors.password_confirmation" class="text-xs text-red-500 mt-1">
            {{ errors.password_confirmation }}
          </p>
        </Field>

        <Field class="md:col-span-2">
          <FieldLabel>Profile Picture</FieldLabel>
          <Input type="file" accept="image/*" @change="handleFileChange" />
          <FieldDescription>Optional. Formats: JPG, PNG (max. 2MB)</FieldDescription>
        </Field>
      </FieldGroup>

      <div class="flex justify-end gap-4 border-t pt-6">
        <Button type="button" variant="outline" @click="router.back()">
          Cancel
        </Button>
        <Button type="submit" :disabled="isLoading">
          {{ isLoading ? 'Creating...' : 'Create Administrator' }}
        </Button>
      </div>
    </form>
  </div>
</template>
