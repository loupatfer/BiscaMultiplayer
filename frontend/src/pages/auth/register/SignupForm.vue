<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import {
  Field,
  FieldDescription,
  FieldGroup,
  FieldLabel,
  FieldSeparator,
} from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const authStore = useAuthStore()

const name = ref('')
const email = ref('')
const nickname = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const photo = ref(null)
const isLoading = ref(false)
const errors = ref({})

const handleFileChange = (event) => {
  const file = event.target.files[0]
  if (file) {
    photo.value = file
  }
}

const validateForm = () => {
  errors.value = {}

  if (!name.value.trim()) {
    errors.value.name = 'Name is required'
  }

  if (!email.value.trim()) {
    errors.value.email = 'Email is required'
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
    errors.value.email = 'Invalid email'
  }

  if (!nickname.value.trim()) {
    errors.value.nickname = 'Nickname is required'
  } else if (nickname.value.length > 20) {
    errors.value.nickname = 'Nickname must be at most 20 characters'
  }

  if (!password.value) {
    errors.value.password = 'Password is required'
  } else if (password.value.length < 8) {
    errors.value.password = 'Password must be at least 8 characters'
  }

  if (password.value !== passwordConfirmation.value) {
    errors.value.passwordConfirmation = 'Passwords do not match'
  }

  return Object.keys(errors.value).length === 0
}

const handleSubmit = async () => {
  if (!validateForm()) {
    return
  }

  isLoading.value = true

  try {
    const formData = new FormData()
    formData.append('name', name.value)
    formData.append('email', email.value)
    formData.append('nickname', nickname.value)
    formData.append('password', password.value)
    formData.append('password_confirmation', passwordConfirmation.value)

    if (photo.value) {
      formData.append('photo_url', photo.value)
    }

    await authStore.register(formData)
    toast.success('Account created successfully!')
    router.push('/dashboard')
  } catch (error) {
    if (error.response?.data?.errors) {
      const serverErrors = error.response.data.errors
      for (const key in serverErrors) {
        errors.value[key] = serverErrors[key][0]
      }
    } else if (error.response?.data?.message) {
      toast.error(error.response.data.message)
    } else {
      toast.error('Error creating account. Please try again.')
    }
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <form :class="cn('flex flex-col gap-6', props.class)" @submit.prevent="handleSubmit">
    <FieldGroup>
      <div class="flex flex-col items-center gap-1 text-center">
        <h1 class="text-2xl font-bold">Create your account</h1>
        <p class="text-muted-foreground text-sm text-balance">
          Fill in the form below to create your account
        </p>
      </div>
      <Field>
        <FieldLabel for="name">Full Name</FieldLabel>
        <Input
          id="name"
          v-model="name"
          type="text"
          placeholder="John Doe"
          required
          :class="{ 'border-red-500': errors.name }"
        />
        <FieldDescription v-if="errors.name" class="text-red-500">{{
          errors.name
        }}</FieldDescription>
      </Field>
      <Field>
        <FieldLabel for="email">Email</FieldLabel>
        <Input
          id="email"
          v-model="email"
          type="email"
          placeholder="email@example.com"
          required
          :class="{ 'border-red-500': errors.email }"
        />
        <FieldDescription v-if="errors.email" class="text-red-500">{{
          errors.email
        }}</FieldDescription>
      </Field>
      <Field>
        <FieldLabel for="nickname">Nickname</FieldLabel>
        <Input
          id="nickname"
          v-model="nickname"
          type="text"
          placeholder="john123"
          required
          :class="{ 'border-red-500': errors.nickname }"
        />
        <FieldDescription v-if="errors.nickname" class="text-red-500">{{
          errors.nickname
        }}</FieldDescription>
      </Field>
      <Field>
        <FieldLabel for="password">Password</FieldLabel>
        <Input
          id="password"
          v-model="password"
          type="password"
          required
          :class="{ 'border-red-500': errors.password }"
        />
        <FieldDescription v-if="errors.password" class="text-red-500">{{
          errors.password
        }}</FieldDescription>
        <FieldDescription v-else>Must be at least 8 characters.</FieldDescription>
      </Field>
      <Field>
        <FieldLabel for="confirm-password">Confirm Password</FieldLabel>
        <Input
          id="confirm-password"
          v-model="passwordConfirmation"
          type="password"
          required
          :class="{ 'border-red-500': errors.passwordConfirmation }"
        />
        <FieldDescription v-if="errors.passwordConfirmation" class="text-red-500">{{
          errors.passwordConfirmation
        }}</FieldDescription>
      </Field>
      <Field>
        <FieldLabel for="pfp">Profile Picture</FieldLabel>
        <Input id="pfp" type="file" accept="image/*" @change="handleFileChange" />
        <FieldDescription>Optional. Formats: JPG, PNG, GIF (max. 2MB)</FieldDescription>
      </Field>
      <Field>
        <Button type="submit" :disabled="isLoading" class="w-full">
          {{ isLoading ? 'Creating account...' : 'Create Account' }}
        </Button>
      </Field>
      <FieldSeparator>Or</FieldSeparator>
      <Field>
        <FieldDescription class="px-6 text-center">
          Already have an account?
          <router-link to="/login" class="underline hover:text-primary">Sign in</router-link>
        </FieldDescription>
      </Field>
    </FieldGroup>
  </form>
</template>
