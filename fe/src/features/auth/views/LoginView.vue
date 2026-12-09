<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { LockKeyhole, LogIn } from '@lucide/vue'
import { apiErrorMessage } from '@/api/http'
import { signIn } from '@/features/auth/session'

const route = useRoute()
const router = useRouter()
const email = ref('')
const password = ref('')
const error = ref('')
const submitting = ref(false)

async function submit() {
  error.value = ''
  if (!email.value.trim() || !password.value) {
    error.value = 'Enter your email and password.'
    return
  }
  submitting.value = true
  try {
    await signIn(email.value.trim(), password.value)
    // Only same-site paths ("//evil.example" would leave the app). Home sends each role to its own first screen.
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') && !route.query.redirect.startsWith('//') ? route.query.redirect : '/'
    await router.replace(redirect)
  } catch (failure) {
    error.value = apiErrorMessage(failure, 'Sign-in failed.')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-[#f6f3f7] px-4">
    <form class="w-full max-w-sm rounded-xl border border-[#e7e2e9] bg-white p-6 shadow-[0_12px_32px_rgba(48,36,62,0.08)]" @submit.prevent="submit">
      <div class="mb-5 flex items-center gap-3">
        <span class="flex size-10 items-center justify-center rounded-lg bg-[#f2ebf8] text-[#6f4a95]"><LockKeyhole :size="18" /></span>
        <div><h1 class="font-serif text-2xl text-[#30243e]">Staff sign-in</h1><p class="text-xs text-[#7d7583]">CTHM Hotel front office</p></div>
      </div>
      <label class="block text-sm font-semibold text-[#675e70]">Email<input v-model="email" type="email" autocomplete="username" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="frontdesk@hotel.test" /></label>
      <label class="block text-sm font-semibold text-[#675e70] mt-3">Password<input v-model="password" type="password" autocomplete="current-password" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
      <p v-if="error" class="mt-3 text-xs text-[#a25454]" role="alert">{{ error }}</p>
      <button type="submit" class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66] mt-5 w-full" :disabled="submitting"><LogIn :size="14" /> {{ submitting ? 'Signing in…' : 'Sign in' }}</button>
    </form>
  </main>
</template>
