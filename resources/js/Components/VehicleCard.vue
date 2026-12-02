<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Icon from '@/Components/Icon.vue';

const props = defineProps({
    vehicle: { type: Object, required: true },
    featured: { type: Boolean, default: false },
    basePath: { type: String, default: '/inventory' },
});

const failed = ref(false);
const photoUrl = computed(() => props.vehicle.image_medium || props.vehicle.image || props.vehicle.image_thumb);
const hasPhoto = computed(() => !failed.value && photoUrl.value && !photoUrl.value.includes('/product-placeholder.'));
watch(photoUrl, () => { failed.value = false; });

const formattedStock = computed(() => {
    if (!props.vehicle.stock_number || props.vehicle.is_demo) return '';
    return `#${String(props.vehicle.stock_number).replace(/^#/, '')}`;
});

const hasConfirmedMileage = computed(() => Boolean(props.vehicle.mileage && props.vehicle.mileage !== '-'));
const vehicleUrl = computed(() => `${props.basePath}/${props.vehicle.slug}`);

const specPills = computed(() => [
    hasConfirmedMileage.value ? { label: 'Mileage', value: props.vehicle.mileage } : null,
    props.vehicle.transmission ? { label: 'Trans', value: String(props.vehicle.transmission).replace(/_/g, ' ') } : null,
    props.vehicle.drivetrain ? { label: 'Drive', value: String(props.vehicle.drivetrain).toUpperCase() } : null,
    props.vehicle.body_type ? { label: 'Style', value: String(props.vehicle.body_type).replace(/_/g, ' ') } : null,
].filter(Boolean).slice(0, 3));
</script>

<template>
    <article class="vehicle-card" :class="{ 'is-featured-single': featured }">
        <Link :href="vehicleUrl" class="vehicle-card-photo" :aria-label="`View ${vehicle.name}`">
            <img
                v-if="hasPhoto"
                :src="photoUrl"
                :alt="vehicle.name"
                width="800"
                height="600"
                loading="lazy"
                decoding="async"
                @error="failed = true"
            >
            <div v-else class="vehicle-photo-placeholder">
                <Icon name="car" />
                <span>Photos coming soon</span>
            </div>

            <div class="vehicle-card-badges">
                <span v-if="vehicle.body_type" class="vehicle-card-badge">{{ vehicle.body_type }}</span>
                <span v-if="formattedStock" class="vehicle-card-stock">{{ formattedStock }}</span>
            </div>
        </Link>

        <div class="vehicle-card-content">
            <div class="vehicle-card-heading">
                <div class="vehicle-card-meta-row">
                    <span>{{ vehicle.condition || 'Used' }}<template v-if="vehicle.year"> · {{ vehicle.year }}</template> · {{ vehicle.make || 'Pre-Owned' }}</span>
                    <span v-if="formattedStock" class="vehicle-card-stock-inline">Stock {{ formattedStock }}</span>
                </div>
                <h3>
                    <Link :href="vehicleUrl">{{ vehicle.name }}</Link>
                </h3>
            </div>

            <dl v-if="specPills.length" class="vehicle-card-spec-grid">
                <div v-for="item in specPills" :key="item.label">
                    <dt>{{ item.label }}</dt>
                    <dd>{{ item.value }}</dd>
                </div>
            </dl>

            <div class="vehicle-card-bottom">
                <div class="vehicle-card-price-block">
                    <span>Our Price</span>
                    <strong>{{ vehicle.price || 'Price on request' }}</strong>
                </div>
                <Link
                    :href="vehicleUrl"
                    class="btn-dark vehicle-card-cta"
                    :aria-label="`View details for ${vehicle.name}`"
                >
                    <span>View Details</span>
                    <Icon name="arrow-right" />
                </Link>
            </div>
        </div>
    </article>
</template>
