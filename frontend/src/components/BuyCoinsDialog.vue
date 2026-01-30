<script setup>
import { ref, computed, watch } from 'vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { useAPIStore } from '@/stores/api'
import {
  X,
  Coins,
  CreditCard,
  Smartphone,
  Mail,
  Building2,
  Wallet,
  AlertCircle,
  CheckCircle2,
  Loader2,
} from 'lucide-vue-next'

const props = defineProps({
  open: { type: Boolean, default: false },
})

const emit = defineEmits(['update:open', 'success'])

const apiStore = useAPIStore()

const paymentType = ref('MBWAY')
const reference = ref('')
const amount = ref(1)
const loading = ref(false)
const error = ref('')
const success = ref(false)

const paymentMethods = [
  {
    id: 'MBWAY',
    name: 'MB WAY',
    icon: Smartphone,
    placeholder: '9XXXXXXXX',
    hint: '9 digits starting with 9',
  },
  {
    id: 'PAYPAL',
    name: 'PayPal',
    icon: Mail,
    placeholder: 'email@example.com',
    hint: 'Valid email address',
  },
  {
    id: 'IBAN',
    name: 'IBAN',
    icon: Building2,
    placeholder: 'PT50123456781234567812349',
    hint: '2 letters + 23 digits',
  },
  {
    id: 'MB',
    name: 'Multibanco',
    icon: Wallet,
    placeholder: '12345-123456789',
    hint: '5 digits - 9 digits',
  },
  {
    id: 'VISA',
    name: 'Visa',
    icon: CreditCard,
    placeholder: '4XXXXXXXXXXXXXXX',
    hint: '16 digits starting with 4',
  },
]

const selectedMethod = computed(() => paymentMethods.find((m) => m.id === paymentType.value))
const coinsToReceive = computed(() => amount.value * 10)

const isValidReference = computed(() => {
  const ref = reference.value.trim()
  if (!ref) return false

  switch (paymentType.value) {
    case 'MBWAY':
      return /^9\d{8}$/.test(ref)
    case 'PAYPAL':
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(ref)
    case 'IBAN':
      return /^[A-Z]{2}\d{23}$/.test(ref)
    case 'MB':
      return /^\d{5}-\d{9}$/.test(ref)
    case 'VISA':
      return /^4\d{15}$/.test(ref)
    default:
      return false
  }
})

const isValidAmount = computed(() => {
  const val = parseInt(amount.value)
  return !isNaN(val) && val >= 1 && val <= 99 && Number.isInteger(val)
})

const canSubmit = computed(() => isValidReference.value && isValidAmount.value && !loading.value)

const close = () => {
  emit('update:open', false)
  // Reset after animation
  setTimeout(() => {
    paymentType.value = 'MBWAY'
    reference.value = ''
    amount.value = 1
    error.value = ''
    success.value = false
  }, 200)
}

const submitPurchase = async () => {
  if (!canSubmit.value) return

  loading.value = true
  error.value = ''

  try {
    await apiStore.purchaseCoins({
      type: paymentType.value,
      reference: reference.value.trim(),
      value: parseInt(amount.value),
    })
    success.value = true
    emit('success')
    setTimeout(() => {
      close()
    }, 1500)
  } catch (err) {
    if (err.response?.data?.errors) {
      const errors = err.response.data.errors
      error.value = Object.values(errors).flat().join(' ')
    } else if (err.response?.data?.message) {
      error.value = err.response.data.message
    } else {
      error.value = 'An unexpected error occurred. Please try again.'
    }
  } finally {
    loading.value = false
  }
}

// Reset reference when payment type changes
watch(paymentType, () => {
  reference.value = ''
  error.value = ''
})
</script>

<template>
  <Teleport to="body">
    <Transition
      enter-active-class="transition ease-out duration-200"
      enter-from-class="opacity-0"
      enter-to-class="opacity-100"
      leave-active-class="transition ease-in duration-150"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4"
        @click.self="close"
      >
        <Transition
          enter-active-class="transition ease-out duration-200"
          enter-from-class="opacity-0 scale-95"
          enter-to-class="opacity-100 scale-100"
          leave-active-class="transition ease-in duration-150"
          leave-from-class="opacity-100 scale-100"
          leave-to-class="opacity-0 scale-95"
        >
          <Card v-if="open" class="w-full max-w-md border-none shadow-2xl">
            <CardHeader class="relative">
              <button
                @click="close"
                class="absolute right-4 top-4 p-1 rounded-full hover:bg-muted transition-colors"
              >
                <X class="h-5 w-5 text-muted-foreground" />
              </button>
              <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-full bg-primary/10 flex items-center justify-center">
                  <Coins class="h-6 w-6 text-primary" />
                </div>
                <div>
                  <CardTitle class="text-xl">Buy Coins</CardTitle>
                  <CardDescription>€1 = 10 coins</CardDescription>
                </div>
              </div>
            </CardHeader>

            <CardContent class="space-y-6">
              <!-- Success State -->
              <div v-if="success" class="text-center py-8">
                <div
                  class="w-16 h-16 rounded-full bg-green-500/10 flex items-center justify-center mx-auto mb-4"
                >
                  <CheckCircle2 class="h-8 w-8 text-green-500" />
                </div>
                <p class="text-lg font-medium text-green-500">Purchase Successful!</p>
                <p class="text-muted-foreground">
                  {{ coinsToReceive }} coins have been added to your account.
                </p>
              </div>

              <template v-else>
                <!-- Payment Method Selection -->
                <div class="space-y-3">
                  <Label class="text-sm font-medium">Payment Method</Label>
                  <div class="grid grid-cols-5 gap-2">
                    <button
                      v-for="method in paymentMethods"
                      :key="method.id"
                      @click="paymentType = method.id"
                      class="flex flex-col items-center gap-1 p-3 rounded-lg border-2 transition-all hover:border-primary/50"
                      :class="
                        paymentType === method.id ? 'border-primary bg-primary/5' : 'border-border'
                      "
                    >
                      <component
                        :is="method.icon"
                        class="h-5 w-5"
                        :class="
                          paymentType === method.id ? 'text-primary' : 'text-muted-foreground'
                        "
                      />
                      <span
                        class="text-xs font-medium"
                        :class="
                          paymentType === method.id ? 'text-primary' : 'text-muted-foreground'
                        "
                      >
                        {{ method.id }}
                      </span>
                    </button>
                  </div>
                </div>

                <!-- Reference Input -->
                <div class="space-y-2">
                  <Label for="reference" class="text-sm font-medium"
                    >{{ selectedMethod?.name }} Reference</Label
                  >
                  <Input
                    id="reference"
                    v-model="reference"
                    :placeholder="selectedMethod?.placeholder"
                    class="font-mono"
                    :class="{
                      'border-destructive focus-visible:ring-destructive':
                        reference && !isValidReference,
                    }"
                  />
                  <p class="text-xs text-muted-foreground">{{ selectedMethod?.hint }}</p>
                </div>

                <!-- Amount Input -->
                <div class="space-y-2">
                  <Label for="amount" class="text-sm font-medium">Amount (€)</Label>
                  <div class="flex items-center gap-4">
                    <Input
                      id="amount"
                      v-model.number="amount"
                      type="number"
                      min="1"
                      max="99"
                      step="1"
                      class="w-24 text-center font-bold text-lg"
                      :class="{
                        'border-destructive focus-visible:ring-destructive': !isValidAmount,
                      }"
                    />
                    <div class="flex-1 flex items-center gap-2 text-muted-foreground">
                      <span>=</span>
                      <Coins class="h-5 w-5 text-yellow-500" />
                      <span class="font-bold text-foreground text-lg">{{ coinsToReceive }}</span>
                      <span>coins</span>
                    </div>
                  </div>
                  <p class="text-xs text-muted-foreground">Min: €1, Max: €99</p>
                </div>

                <!-- Quick Amount Buttons -->
                <div class="flex gap-2">
                  <Button
                    v-for="val in [5, 10, 20, 50]"
                    :key="val"
                    variant="outline"
                    size="sm"
                    class="flex-1"
                    @click="amount = val"
                    :class="{ 'border-primary bg-primary/5': amount === val }"
                  >
                    €{{ val }}
                  </Button>
                </div>

                <!-- Error Message -->
                <div
                  v-if="error"
                  class="flex items-start gap-2 p-3 rounded-lg bg-destructive/10 text-destructive"
                >
                  <AlertCircle class="h-5 w-5 shrink-0 mt-0.5" />
                  <p class="text-sm">{{ error }}</p>
                </div>

                <!-- Submit Button -->
                <Button
                  class="w-full gap-2"
                  size="lg"
                  :disabled="!canSubmit"
                  @click="submitPurchase"
                >
                  <Loader2 v-if="loading" class="h-5 w-5 animate-spin" />
                  <CreditCard v-else class="h-5 w-5" />
                  {{ loading ? 'Processing...' : `Pay €${amount} for ${coinsToReceive} coins` }}
                </Button>

                <p class="text-xs text-center text-muted-foreground">
                  Thank you for financing G36 Development Program!
                </p>
              </template>
            </CardContent>
          </Card>
        </Transition>
      </div>
    </Transition>
  </Teleport>
</template>
