<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import playingCards from '@/images/playingCards.png'

import {
  Field,
  FieldDescription,
  FieldGroup,
  FieldLabel,
  FieldSeparator,
} from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { useAuthStore } from '@/stores/auth'
import { useSocketStore } from '@/stores/socket'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const authStore = useAuthStore()
const socketStore = useSocketStore()

const email = ref('')
const password = ref('')
const isLoading = ref(false)
const error = ref('')

const handleSubmit = async () => {
  error.value = ''

  if (!email.value.trim() || !password.value) {
    error.value = 'Please fill in all fields'
    return
  }

  isLoading.value = true

  try {
    const user = await authStore.login({
      email: email.value,
      password: password.value,
    })

    // Join socket after successful login
    socketStore.emitJoin(user)

    toast.success('Login successful!')
    if (user.type === 'A') {
      router.push('/admin')
    } else {
      router.push('/dashboard')
    }
  } catch (err) {
    if (err.response?.data?.message) {
      error.value = err.response.data.message
    } else if (err.response?.data?.errors?.email) {
      error.value = err.response.data.errors.email[0]
    } else {
      error.value = 'Invalid credentials. Please try again.'
    }
    toast.error(error.value)
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <div :class="cn('flex flex-col gap-6', props.class)">
    <Card class="overflow-hidden p-0">
      <CardContent class="grid p-0 md:grid-cols-2">
        <form class="p-6 md:p-8" @submit.prevent="handleSubmit">
          <FieldGroup>
            <router-link
              to="/landing"
              class="text-xs text-muted-foreground hover:text-primary transition-colors self-start pb-2"
            >
              ← Back to landing page
            </router-link>
            <div class="flex flex-col items-center gap-2 text-center">
              <h1 class="text-2xl font-bold">Welcome back</h1>
              <p class="text-muted-foreground text-balance">Login to your Bisca account</p>
            </div>
            <Field>
              <FieldLabel for="email"> Email </FieldLabel>
              <Input
                id="email"
                v-model="email"
                type="email"
                placeholder="m@example.com"
                required
                :class="{ 'border-red-500': error }"
              />
            </Field>
            <Field>
              <div class="flex items-center">
                <FieldLabel for="password"> Password </FieldLabel>
              </div>
              <Input
                id="password"
                v-model="password"
                type="password"
                placeholder="••••••••••"
                required
                :class="{ 'border-red-500': error }"
              />
              <FieldDescription v-if="error" class="text-red-500">{{ error }}</FieldDescription>
            </Field>
            <Field>
              <Button type="submit" :disabled="isLoading" class="w-full">
                {{ isLoading ? 'Logging in...' : 'Login' }}
              </Button>
            </Field>
            <FieldSeparator class="*:data-[slot=field-separator-content]:bg-card">
              Or
            </FieldSeparator>
            <FieldDescription class="text-center">
              Don't have an account?
              <router-link to="/register" class="underline hover:text-primary">Sign up</router-link>
            </FieldDescription>
          </FieldGroup>
        </form>
        <div class="bg-muted relative hidden md:block">
          <img
            :src="playingCards"
            alt="Image"
            class="absolute inset-0 h-full w-full object-cover dark:brightness-[0.2] dark:grayscale"
          />
        </div>
      </CardContent>
    </Card>
  </div>
</template>
