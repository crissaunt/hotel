<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ShieldAlert } from '@lucide/vue'
import { currentUser, signOut } from '@/features/auth/session'
import { firstAllowedPath } from '@/router'

const route = useRoute()
const router = useRouter()
const home = computed(() => firstAllowedPath())
const roles = computed(() => (currentUser.value?.roles || []).map((role) => role.replaceAll('_', ' ')).join(', ') || 'no active role')

async function switchUser() {
  await signOut()
  await router.replace({ name: 'login', query: route.query.from ? { redirect: String(route.query.from) } : {} })
}
</script>

<template>
  <section class="mx-auto flex max-w-[460px] flex-col items-center py-16 text-center">
    <span class="flex size-11 items-center justify-center rounded-full bg-[#f6eef8] text-[#73568e]"><ShieldAlert :size="20" /></span>
    <h1 class="mt-4 font-serif text-2xl text-[#30283a]">{{ home ? 'This screen is not part of your role' : 'Your account has no access yet' }}</h1>
    <p class="mt-2 text-xs leading-5 text-[#7b6f80]">
      You are signed in as <strong>{{ currentUser?.name }}</strong> ({{ roles }}).
      <template v-if="home">Ask an administrator if you need this screen.</template>
      <template v-else>An administrator needs to give your account an active role in the admin portal.</template>
    </p>
    <div class="mt-6 flex gap-2">
      <RouterLink v-if="home" :to="home" class="rounded-md bg-cthm-plum px-4 py-2 text-xs font-semibold text-white">Go to my screens</RouterLink>
      <button class="rounded-md border border-[#e3dbe6] px-4 py-2" @click="switchUser"><span class="text-xs font-semibold text-[#5c4766]">Sign in as someone else</span></button>
    </div>
  </section>
</template>
