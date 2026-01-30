<script setup>
import { GalleryVerticalEnd } from 'lucide-vue-next'
import SignupForm from '@/pages/auth/register/SignupForm.vue'
import playingCards from '@/images/playingCards.png'
</script>
<template>
  <div class="grid min-h-svh lg:grid-cols-2">
    <div class="flex flex-col gap-4 p-6 md:p-10">
      <div class="flex justify-center gap-2 md:justify-start">
        <a href="/landing" class="flex items-center gap-2 font-medium">
          <div
            class="bg-primary text-primary-foreground flex size-6 items-center justify-center rounded-md"
          >
            <GalleryVerticalEnd class="size-4" />
          </div>
          Bisca
        </a>
      </div>
      <div class="flex flex-1 items-center justify-center">
        <div class="w-full max-w-xs">
          <SignupForm />
        </div>
      </div>
    </div>
    <div class="relative hidden lg:block overflow-hidden p-4 md:p-6 lg:p-8">
      <img
        :src="playingCards"
        alt="Cartas de Bisca"
        class="absolute inset-0 h-[calc(100%-2rem)] w-[calc(100%-2rem)] md:h-[calc(100%-3rem)] md:w-[calc(100%-3rem)] lg:h-[calc(100%-4rem)] lg:w-[calc(100%-4rem)] object-cover object-center rounded-3xl m-auto shadow-2xl ring-1 ring-gray-900/10"
      />
    </div>
  </div>
</template>
<script></script>
