<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import Icon from '@/Components/Icon.vue';

const props = defineProps({
    images: { type: Array, default: () => [] },
    name: { type: String, required: true },
});

const index = ref(0);
const failed = ref([]);
const dialog = ref(null);
const touchStartX = ref(0);

const photos = computed(() => props.images.filter(image => image.url && !image.url.includes('/product-placeholder.') && !failed.value.includes(image.url)));
const current = computed(() => photos.value[index.value] || photos.value[0]);

const next = () => {
    if (photos.value.length) index.value = (index.value + 1) % photos.value.length;
};
const previous = () => {
    if (photos.value.length) index.value = (index.value + photos.value.length - 1) % photos.value.length;
};
const failedImage = url => {
    failed.value.push(url);
    index.value = 0;
};
const open = async () => {
    await nextTick();
    dialog.value?.showModal();
};
const onTouchStart = (event) => {
    touchStartX.value = event.changedTouches?.[0]?.clientX ?? 0;
};
const onTouchEnd = (event) => {
    const endX = event.changedTouches?.[0]?.clientX ?? 0;
    const delta = endX - touchStartX.value;
    if (Math.abs(delta) > 40) {
        if (delta < 0) next();
        else previous();
    }
};
watch(() => props.images, () => {
    index.value = 0;
    failed.value = [];
});
</script>

<template>
    <div class="vehicle-gallery" tabindex="0" @keydown.left.prevent="previous" @keydown.right.prevent="next">
        <div class="gallery-stage" @touchstart.passive="onTouchStart" @touchend.passive="onTouchEnd">
            <button v-if="current" type="button" class="gallery-main-image" aria-label="Enlarge vehicle photo" @click="open">
                <img
                    :src="current.url"
                    :alt="current.alt || name"
                    width="1200"
                    height="750"
                    fetchpriority="high"
                    decoding="async"
                    @error="failedImage(current.url)"
                >
                <span class="gallery-enlarge"><Icon name="search" /> Fullscreen ({{ index + 1 }}/{{ photos.length }})</span>
            </button>
            <div v-else class="vehicle-photo-placeholder">
                <Icon name="car" />
                <span>Photos coming soon</span>
            </div>
            <div v-if="photos.length > 1" class="gallery-arrows">
                <button type="button" aria-label="Previous photo" @click="previous"><Icon name="arrow-left" /></button>
                <span aria-live="polite">{{ index + 1 }} / {{ photos.length }}</span>
                <button type="button" aria-label="Next photo" @click="next"><Icon name="arrow-right" /></button>
            </div>
        </div>

        <div v-if="photos.length > 1" class="gallery-thumbnails" aria-label="Choose a vehicle photo">
            <button
                v-for="(image, photoIndex) in photos"
                :key="image.url"
                type="button"
                :aria-label="`View photo ${photoIndex + 1}`"
                :aria-current="index === photoIndex ? 'true' : undefined"
                :class="{ 'is-active': index === photoIndex }"
                @click="index = photoIndex"
            >
                <img
                    :src="image.url"
                    :alt="image.alt || `${name}, photo ${photoIndex + 1}`"
                    width="120"
                    height="80"
                    loading="lazy"
                    decoding="async"
                    @error="failedImage(image.url)"
                >
            </button>
        </div>

        <dialog
            ref="dialog"
            class="gallery-lightbox"
            aria-label="Vehicle photo gallery"
            @click="event => { if (event.target === dialog) dialog.close(); }"
            @keydown.left.prevent="previous"
            @keydown.right.prevent="next"
        >
            <div class="lightbox-toolbar">
                <span>{{ name }} · Photo {{ index + 1 }} of {{ photos.length }}</span>
                <button type="button" class="icon-close" aria-label="Close photo gallery" autofocus @click="dialog.close()">×</button>
            </div>
            <div class="lightbox-stage" @touchstart.passive="onTouchStart" @touchend.passive="onTouchEnd">
                <img v-if="current" :src="current.url" :alt="current.alt || name" class="lightbox-image">
            </div>
            <div class="lightbox-bottom">
                <button type="button" class="btn-outline-light" :disabled="photos.length < 2" @click="previous"><Icon name="arrow-left" />Previous</button>
                <span aria-live="polite">{{ index + 1 }} / {{ photos.length }}</span>
                <button type="button" class="btn-outline-light" :disabled="photos.length < 2" @click="next">Next<Icon name="arrow-right" /></button>
            </div>
        </dialog>
    </div>
</template>
