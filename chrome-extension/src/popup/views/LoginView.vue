<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { canChangeServer } from '@/lib/config';
import { getSettings, setApiBaseUrl, takeSignInMessage } from '@/lib/storage';

const emit = defineEmits<{ 'logged-in': [] }>();

const apiBaseUrl = ref('');
const canChange = canChangeServer();
const showSettings = ref(false);
const submitting = ref(false);
const error = ref<string | null>(null);

onMounted(async () => {
    apiBaseUrl.value = (await getSettings()).apiBaseUrl;
    // The popup closes while someone signs in, so this is how the last try ended.
    error.value = await takeSignInMessage();
});

async function onSubmit() {
    error.value = null;
    submitting.value = true;
    try {
        if (canChange && apiBaseUrl.value) await setApiBaseUrl(apiBaseUrl.value.replace(/\/$/, ''));
        // The service worker does the rest (background/service-worker.ts).
        error.value = (await chrome.runtime.sendMessage({ type: 'sign-in' })) ?? null;
        if (error.value === null) emit('logged-in');
    } catch {
        error.value = 'Something went wrong. Please try again.';
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <form class="login" @submit.prevent="onSubmit">
        <img src="/icons/icon-128.png" alt="" width="64" height="64" />
        <h1>Your AniTrack list, one click away</h1>

        <button
            v-if="canChange"
            type="button"
            class="btn-ghost toggle-settings"
            @click="showSettings = !showSettings"
        >
            {{ showSettings ? 'Hide' : 'Advanced' }} settings
        </button>

        <div v-if="showSettings" class="field">
            <label for="api">Server</label>
            <input id="api" v-model="apiBaseUrl" type="url" placeholder="https://anitrack.app" />
        </div>

        <p v-if="error" class="error" role="alert">{{ error }}</p>

        <button type="submit" class="btn" :disabled="submitting">
            {{ submitting ? 'Waiting for AniTrack…' : 'Sign in with AniTrack' }}
        </button>

        <p class="hint muted">
            Opens AniTrack, where you approve it. New here? You can make an account there too.
        </p>
    </form>
</template>

<style scoped>
.login {
    padding: 20px 16px;
    display: flex;
    flex-direction: column;
}
h1 {
    font-size: 16px;
    margin: 12px 0 16px;
}
.toggle-settings {
    align-self: flex-start;
    margin: -4px 0 8px;
    font-size: 12px;
}
.hint {
    margin-top: 12px;
    font-size: 11px;
    line-height: 1.4;
}
</style>
