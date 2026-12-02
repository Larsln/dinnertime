<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { KeyRound } from 'lucide-vue-next';
import { startOidcLogin } from '@/lib/oidc';
import { useToasts } from '@/composables/useToasts';
import { useSessionStore } from '@/stores/session';
import AppLogo from '@/components/AppLogo.vue';
import AppButton from '@/components/ui/AppButton.vue';
import TextField from '@/components/ui/TextField.vue';

/**
 * Sign-in with a local account or, if the server offers one, the
 * identity provider.
 */
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const { showError } = useToasts();

const username = ref('');
const password = ref('');
const isSubmitting = ref(false);
const offersPassword = computed(() => session.server?.auth_methods.includes('password') ?? true);
const providerLabel = computed(() => {
    const name = session.server?.oidc?.name;

    return name ? t('auth.signInWith', { name }) : t('auth.signInWithProvider');
});

onMounted(() => session.loadServer().catch(showError));

async function submit(): Promise<void> {
    isSubmitting.value = true;

    try {
        await session.login(username.value, password.value);
        await router.push({ name: 'recipes' });
    } catch (error) {
        showError(error);
    } finally {
        isSubmitting.value = false;
    }
}

async function signInWithProvider(): Promise<void> {
    if (session.server?.oidc) {
        await startOidcLogin(session.server.oidc).catch(showError);
    }
}
</script>

<template>
    <div class="flex min-h-dvh items-center justify-center bg-paper px-4 py-10 text-ink">
        <div class="w-full max-w-sm">
            <div class="flex flex-col items-center text-center">
                <AppLogo class="size-20" />
                <h1 class="mt-5 font-display text-3xl font-bold tracking-tight text-ink">
                    {{ session.server?.name ?? t('app.name') }}
                </h1>
                <p class="mt-1 text-sm text-ink-muted">{{ t('auth.welcome') }}</p>
            </div>
            <div class="mt-8 space-y-4 rounded-card border border-line bg-surface p-6">
                <form v-if="offersPassword" class="space-y-4" @submit.prevent="submit">
                    <TextField
                        v-model="username"
                        :label="t('auth.username')"
                        autocomplete="username"
                        required
                    />
                    <TextField
                        v-model="password"
                        type="password"
                        :label="t('auth.password')"
                        autocomplete="current-password"
                        required
                    />
                    <AppButton type="submit" variant="primary" class="w-full" :disabled="isSubmitting">{{
                        t('auth.signIn')
                    }}</AppButton>
                </form>
                <div
                    v-if="offersPassword && session.server?.oidc"
                    class="flex items-center gap-3 text-xs font-semibold tracking-wider text-ink-muted uppercase"
                >
                    <span class="h-px flex-1 bg-line" />{{ t('auth.or') }}<span class="h-px flex-1 bg-line" />
                </div>
                <AppButton
                    v-if="session.server?.oidc"
                    :variant="offersPassword ? 'secondary' : 'primary'"
                    class="w-full"
                    @click="signInWithProvider"
                >
                    <KeyRound class="size-4" />{{ providerLabel }}
                </AppButton>
                <p v-if="!offersPassword && session.server?.oidc" class="text-center text-sm text-ink-muted">
                    {{ t('auth.providerHint') }}
                </p>
            </div>
        </div>
    </div>
</template>
