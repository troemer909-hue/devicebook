<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { decodeFrame, extractToken } from '../../composables/qr';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';

type CameraState = 'idle' | 'starting' | 'scanning' | 'denied' | 'none' | 'unsupported' | 'error';

const { t } = useI18n();
const router = useRouter();
const video = ref<HTMLVideoElement | null>(null);
const canvas = ref<HTMLCanvasElement | null>(null);
const camera = ref<CameraState>('idle');
const message = ref('');
const manual = ref('');
const busy = ref(false);
let stream: MediaStream | null = null;
let timer: ReturnType<typeof setTimeout> | undefined;

function stop() {
    clearTimeout(timer);
    stream?.getTracks().forEach((tr) => tr.stop());
    stream = null;
}
async function start() {
    message.value = '';
    if (!navigator.mediaDevices?.getUserMedia || (typeof window !== 'undefined' && window.isSecureContext === false)) {
        camera.value = 'unsupported';
        return;
    }
    camera.value = 'starting';
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        if (video.value) {
            video.value.srcObject = stream;
            video.value.setAttribute('playsinline', 'true');
            await video.value.play?.();
        }
        camera.value = 'scanning';
        tick();
    } catch (e) {
        const name = (e as { name?: string }).name;
        camera.value = name === 'NotAllowedError' || name === 'SecurityError' ? 'denied' : name === 'NotFoundError' || name === 'OverconstrainedError' ? 'none' : 'error';
    }
}
function tick() {
    timer = setTimeout(() => {
        const v = video.value;
        const c = canvas.value;
        if (camera.value !== 'scanning' || !v || !c) return;
        if (v.videoWidth > 0) {
            c.width = v.videoWidth;
            c.height = v.videoHeight;
            const ctx = c.getContext('2d', { willReadFrequently: true });
            if (ctx) {
                ctx.drawImage(v, 0, 0, c.width, c.height);
                const img = ctx.getImageData(0, 0, c.width, c.height);
                const text = decodeFrame(img.data, img.width, img.height);
                const token = text ? extractToken(text) : null;
                if (token) {
                    void open(token);
                    return;
                }
                if (text) message.value = t('devices.qrForeign'); // lesbarer Code, aber nicht von DeviceBook
            }
        }
        tick();
    }, 150);
}
async function open(token: string) {
    if (busy.value) return;
    busy.value = true;
    stop();
    message.value = '';
    try {
        const res = await api<{ data: { device_id: string } }>('POST', '/api/v1/qr/resolve', { token });
        await router.push({ name: 'device', params: { id: res.data.device_id } });
    } catch (e) {
        message.value = e instanceof ApiError && e.status === 404 ? t('devices.qrInvalidText') : e instanceof ApiError && e.status === 429 ? t('devices.qrTooMany') : t('devices.loadFailed');
        camera.value = 'idle';
    } finally {
        busy.value = false;
    }
}
function submitManual() {
    const token = extractToken(manual.value);
    if (!token) {
        message.value = t('devices.qrFormat');
        return;
    }
    void open(token);
}
onMounted(start);
onBeforeUnmount(stop);
</script>

<template>
    <section>
        <UiPageHeader :title="t('nav.scan')" :subtitle="t('devices.scanSubtitle')" />

        <div v-if="camera === 'scanning' || camera === 'starting'" class="mb-4 max-w-md overflow-hidden rounded border border-[var(--border)]">
            <video ref="video" class="w-full" muted playsinline data-test="video" />
            <canvas ref="canvas" class="hidden" />
        </div>
        <p v-if="camera === 'starting'" role="status" class="text-[var(--muted)]">{{ t('devices.cameraStarting') }}</p>
        <p v-if="camera === 'denied'" role="alert" data-test="denied">{{ t('devices.cameraDenied') }}</p>
        <p v-else-if="camera === 'none'" role="alert" data-test="none">{{ t('devices.cameraNone') }}</p>
        <p v-else-if="camera === 'unsupported'" role="alert" data-test="unsupported">{{ t('devices.cameraUnsupported') }}</p>
        <p v-else-if="camera === 'error'" role="alert" data-test="camera-error">{{ t('devices.cameraError') }}</p>
        <div v-if="['idle', 'denied', 'none', 'error'].includes(camera)" class="mb-4"><UiButton data-test="retry-camera" @click="start">{{ t('devices.cameraRetry') }}</UiButton></div>

        <p v-if="message" role="alert" class="text-[var(--danger)]" data-test="message">{{ message }}</p>

        <form class="mt-6 flex max-w-md flex-col gap-3" novalidate @submit.prevent="submitManual">
            <h2 class="m-0 text-base">{{ t('devices.manualTitle') }}</h2>
            <UiInput v-model="manual" :label="t('devices.manualLabel')" :hint="t('devices.manualHint')" data-test="manual" />
            <div><UiButton variant="primary" type="submit" :disabled="busy || !manual.trim()" data-test="manual-submit">{{ t('devices.open') }}</UiButton></div>
        </form>
    </section>
</template>
