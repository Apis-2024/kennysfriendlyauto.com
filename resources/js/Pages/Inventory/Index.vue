<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import Icon from '@/Components/Icon.vue';
import SeoHead from '@/Components/SeoHead.vue';
import SiteLayout from '@/Layouts/SiteLayout.vue';
import VehicleCard from '@/Components/VehicleCard.vue';
import { trackSearch } from '@/Services/metaTracking';

defineOptions({ layout: SiteLayout });

const props = defineProps({
    vehicles: { type: Object, required: true },
    bodyCounts: { type: Array, default: () => [] },
    totalAvailableCount: { type: Number, default: 0 },
    filters: { type: Object, default: () => ({}) },
    filterOptions: { type: Object, default: () => ({}) },
    catalogPreview: { type: Boolean, default: false },
});

const page = usePage();
const site = computed(() => page.props.site || {});
const openContactModal = inject('openContactModal', null);
const isLoading = ref(false);
const filterBar = ref(null);
const inventoryPath = computed(() => props.catalogPreview ? '/catalog-preview/inventory' : '/inventory');
const homePath = computed(() => props.catalogPreview ? '/catalog-preview' : '/');

const defaults = {
    q: '',
    make: '',
    model: '',
    year_from: '',
    year_to: '',
    price_min: '',
    price_max: '',
    mileage_min: '',
    mileage_max: '',
    body_type: '',
    transmission: '',
    drivetrain: '',
    color: '',
    sort: 'newest',
};

const form = reactive({
    ...defaults,
    ...Object.fromEntries(Object.entries(props.filters).map(([k, v]) => [k, v ?? ''])),
});

watch(
    () => props.filters,
    (value) => {
        Object.assign(
            form,
            defaults,
            Object.fromEntries(Object.entries(value).map(([k, v]) => [k, v ?? ''])),
        );
    },
);

const models = computed(() =>
    (props.filterOptions.models || []).filter((model) => !form.make || model.make_slug === form.make),
);

const labels = {
    q: 'Search',
    make: 'Make',
    model: 'Model',
    year_from: 'From year',
    year_to: 'To year',
    price_min: 'Min price',
    price_max: 'Max price',
    mileage_min: 'Min miles',
    mileage_max: 'Max miles',
    body_type: 'Body style',
    transmission: 'Transmission',
    drivetrain: 'Drivetrain',
    color: 'Color',
};

const activeFilters = computed(() =>
    Object.entries(props.filters)
        .filter(([key, value]) => key !== 'sort' && value !== '' && value !== null)
        .map(([key, value]) => ({ key, value, label: labels[key] || key })),
);

const apply = () => {
    if (isLoading.value) return;
    const query = Object.fromEntries(
        Object.entries(form).filter(([, value]) => value !== '' && value !== null),
    );
    isLoading.value = true;
    router.get(inventoryPath.value, query, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => trackSearch(query),
        onFinish: () => {
            isLoading.value = false;
        },
    });
};

const reset = () => {
    Object.assign(form, defaults);
    apply();
};

const remove = (key) => {
    form[key] = '';
    if (key === 'make') form.model = '';
    apply();
};

const closeFilterDropdowns = (except = null) => {
    filterBar.value?.querySelectorAll('details.inventory-filter-dropdown[open]').forEach((dropdown) => {
        if (dropdown !== except) dropdown.open = false;
    });
};

const onFilterToggle = (event) => {
    if (event.currentTarget.open) closeFilterDropdowns(event.currentTarget);
};

const onFilterSummaryClick = (event) => {
    const dropdown = event.currentTarget.parentElement;
    if (!dropdown.open) closeFilterDropdowns(dropdown);
};

const onDocumentPointerDown = (event) => {
    if (filterBar.value && !filterBar.value.contains(event.target)) closeFilterDropdowns();
};

const onDocumentKeydown = (event) => {
    if (event.key !== 'Escape') return;
    const openDropdown = filterBar.value?.querySelector('details.inventory-filter-dropdown[open]');
    if (!openDropdown) return;
    openDropdown.open = false;
    openDropdown.querySelector('summary')?.focus();
};

onMounted(() => {
    document.addEventListener('pointerdown', onDocumentPointerDown);
    document.addEventListener('keydown', onDocumentKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown);
    document.removeEventListener('keydown', onDocumentKeydown);
});
</script>

<template>
    <SeoHead
        :title="`Cars for Sale in ${site.city}, ${site.state}`"
        :description="`Explore vehicles for sale at ${site.short_name} in ${site.city}, ${site.state_name}. Search by make, budget, body style, mileage, and more.`"
        :robots="catalogPreview ? 'noindex,nofollow' : (page.url.includes('?') ? 'noindex,follow' : 'index,follow')"
    />

    <!-- Compact Inventory Masthead -->
    <section class="inventory-masthead">
        <div class="site-container">
            <nav class="breadcrumbs" aria-label="Breadcrumb">
                <Link :href="homePath">Home</Link>
                <span aria-hidden="true">/</span>
                <span>Inventory</span>
            </nav>

            <div class="inventory-title-row">
                <div>
                    <p class="eyebrow">Pre-Owned Vehicle Lineup · {{ site.city }}, {{ site.state }}</p>
                    <h1>Available Vehicles</h1>
                </div>
                <div class="inventory-masthead-meta">
                    <div class="inventory-count-pill">
                        <strong>{{ vehicles.total }}</strong>
                        <span>Vehicle{{ vehicles.total === 1 ? '' : 's' }} Available</span>
                    </div>
                    <p class="inventory-direct-note">
                        <Icon name="shield" />
                        Direct Purchase Only - Full Payment Required at Time of Sale.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- Full-width catalog with a horizontal filter bar -->
    <section class="inventory-results site-section" :aria-busy="isLoading">
        <div class="site-container">
            <div class="inventory-catalog-grid">
                <aside
                    ref="filterBar"
                    class="inventory-sidebar inventory-horizontal-filters"
                    aria-label="Vehicle filters"
                >
                    <div class="inventory-sidebar-header">
                        <div>
                            <p class="eyebrow">Refine Search</p>
                            <h2>Filter Vehicles</h2>
                        </div>
                        <div class="inventory-sidebar-actions">
                            <button
                                v-if="activeFilters.length"
                                type="button"
                                class="clear-link"
                                @click="reset"
                            >
                                Reset All
                            </button>
                        </div>
                    </div>

                    <form class="inventory-filter-form" @submit.prevent="apply">
                        <div class="filter-group filter-search">
                            <label class="filter-field">
                                <span class="form-label">Keyword or Stock #</span>
                                <div class="search-input-wrap">
                                    <Icon name="search" />
                                    <input
                                        v-model="form.q"
                                        type="search"
                                        maxlength="120"
                                        placeholder="Make, model, or stock #"
                                        class="form-input-dark"
                                    >
                                </div>
                            </label>
                        </div>

                        <div class="filter-group filter-two-col filter-make-model">
                            <label class="filter-field">
                                <span class="form-label">Make</span>
                                <select v-model="form.make" class="form-select-dark" @change="form.model = ''">
                                    <option value="">All makes</option>
                                    <option v-for="make in filterOptions.makes" :key="make.slug" :value="make.slug">
                                        {{ make.name }}
                                    </option>
                                </select>
                            </label>

                            <label class="filter-field">
                                <span class="form-label">Model</span>
                                <select v-model="form.model" class="form-select-dark">
                                    <option value="">All models</option>
                                    <option v-for="model in models" :key="model.slug" :value="model.slug">
                                        {{ model.name }}
                                    </option>
                                </select>
                            </label>
                        </div>

                        <div class="filter-group filter-body">
                            <label class="filter-field">
                                <span class="form-label">Body Style</span>
                                <select v-model="form.body_type" class="form-select-dark">
                                    <option value="">All body styles</option>
                                    <option v-for="(label, value) in filterOptions.bodyTypes" :key="value" :value="value">
                                        {{ label }}
                                    </option>
                                </select>
                            </label>
                        </div>

                        <details class="inventory-filter-dropdown is-align-right" @toggle="onFilterToggle">
                            <summary @click="onFilterSummaryClick">Price <span v-if="form.price_min || form.price_max" class="filter-active-dot" aria-label="active filter"></span></summary>
                            <div class="inventory-filter-panel">
                                <div class="filter-group filter-two-col">
                                    <label class="filter-field"><span class="form-label">Min Price ($)</span><input v-model="form.price_min" type="number" min="0" placeholder="No min" class="form-input-dark"></label>
                                    <label class="filter-field"><span class="form-label">Max Price ($)</span><input v-model="form.price_max" type="number" min="0" placeholder="No max" class="form-input-dark"></label>
                                </div>
                            </div>
                        </details>

                        <details class="inventory-filter-dropdown" @toggle="onFilterToggle">
                            <summary @click="onFilterSummaryClick">Year <span v-if="form.year_from || form.year_to" class="filter-active-dot" aria-label="active filter"></span></summary>
                            <div class="inventory-filter-panel">
                                <div class="filter-group filter-two-col">
                                    <label class="filter-field"><span class="form-label">From</span><input v-model="form.year_from" type="number" min="1900" placeholder="Min year" class="form-input-dark"></label>
                                    <label class="filter-field"><span class="form-label">To</span><input v-model="form.year_to" type="number" min="1900" placeholder="Max year" class="form-input-dark"></label>
                                </div>
                            </div>
                        </details>

                        <details class="inventory-filter-dropdown" @toggle="onFilterToggle">
                            <summary @click="onFilterSummaryClick">Mileage <span v-if="form.mileage_min || form.mileage_max" class="filter-active-dot" aria-label="active filter"></span></summary>
                            <div class="inventory-filter-panel">
                                <div class="filter-group filter-two-col">
                                    <label class="filter-field"><span class="form-label">Min Mileage</span><input v-model="form.mileage_min" type="number" min="0" placeholder="0 mi" class="form-input-dark"></label>
                                    <label class="filter-field"><span class="form-label">Max Mileage</span><input v-model="form.mileage_max" type="number" min="0" placeholder="Any mi" class="form-input-dark"></label>
                                </div>
                            </div>
                        </details>

                        <details class="inventory-filter-dropdown is-align-right" @toggle="onFilterToggle">
                            <summary @click="onFilterSummaryClick">More <span v-if="form.transmission || form.drivetrain || form.color" class="filter-active-dot" aria-label="active filter"></span></summary>
                            <div class="inventory-filter-panel">
                                <div class="filter-group filter-two-col">
                                    <label class="filter-field">
                                        <span class="form-label">Transmission</span>
                                        <select v-model="form.transmission" class="form-select-dark"><option value="">Any</option><option v-for="(label, value) in filterOptions.transmissions" :key="value" :value="value">{{ label }}</option></select>
                                    </label>
                                    <label class="filter-field">
                                        <span class="form-label">Drivetrain</span>
                                        <select v-model="form.drivetrain" class="form-select-dark"><option value="">Any</option><option v-for="(label, value) in filterOptions.drivetrains" :key="value" :value="value">{{ label }}</option></select>
                                    </label>
                                </div>
                                <div class="filter-group">
                                    <label class="filter-field"><span class="form-label">Exterior Color</span><select v-model="form.color" class="form-select-dark"><option value="">All colors</option><option v-for="color in filterOptions.colors" :key="color" :value="color">{{ color }}</option></select></label>
                                </div>
                            </div>
                        </details>

                        <div class="filter-submit-stack">
                            <button type="submit" class="btn-primary w-full" :disabled="isLoading">
                                <span>Apply Filters</span>
                                <Icon name="arrow-right" />
                            </button>
                        </div>
                    </form>
                </aside>

                <!-- Results Main Area -->
                <div class="inventory-main-column">
                    <div class="results-toolbar">
                        <p aria-live="polite" class="results-summary-text">
                            Showing <strong>{{ vehicles.total }}</strong> vehicle{{ vehicles.total === 1 ? '' : 's' }}
                            {{ activeFilters.length ? 'matching your criteria' : 'in our current inventory' }}
                            <span v-if="isLoading" class="results-updating"> · Updating…</span>
                        </p>

                        <label class="inventory-sort">
                            <span>Sort by</span>
                            <select v-model="form.sort" @change="apply">
                                <option value="newest">Recently listed</option>
                                <option value="price_asc">Price: low to high</option>
                                <option value="price_desc">Price: high to low</option>
                                <option value="year_desc">Year: newest first</option>
                                <option value="year_asc">Year: oldest first</option>
                                <option value="mileage_asc">Mileage: low to high</option>
                                <option value="mileage_desc">Mileage: high to low</option>
                            </select>
                        </label>
                    </div>

                    <div v-if="activeFilters.length" class="active-filters">
                        <button
                            v-for="filter in activeFilters"
                            :key="filter.key"
                            type="button"
                            :aria-label="`Remove ${filter.label} filter: ${filter.value}`"
                            @click="remove(filter.key)"
                        >
                            <span>{{ filter.label }}: <strong>{{ filter.value }}</strong></span>
                            <span aria-hidden="true">×</span>
                        </button>
                        <button type="button" class="active-filter-clear-all" @click="reset">
                            Reset all
                        </button>
                    </div>

                    <div v-if="vehicles.data.length === 1" class="inventory-single-layout is-catalog" :class="{ 'is-loading': isLoading }">
                        <VehicleCard :vehicle="vehicles.data[0]" :base-path="inventoryPath" />
                        <aside class="inventory-single-aside">
                            <p class="dealer-kicker">Need help finding a vehicle?</p>
                            <h3>Call or message our {{ site.city }} location.</h3>
                            <p>Ask about current availability, confirm pricing and stock details, or let our team know the body style you are looking for.</p>
                            <div class="button-row">
                                <button
                                    v-if="openContactModal"
                                    type="button"
                                    class="btn-primary"
                                    @click="openContactModal({ source: 'inventory' })"
                                >
                                    <span>Ask Our Team</span>
                                    <Icon name="send" />
                                </button>
                                <a :href="`tel:${site.phone_tel}`" class="btn-secondary" data-track-source="inventory">
                                    <Icon name="phone" />
                                    <span>{{ site.phone }}</span>
                                </a>
                            </div>
                        </aside>
                    </div>

                    <div
                        v-else-if="vehicles.data.length"
                        class="vehicle-grid inventory-vehicle-grid"
                        :class="{ 'is-loading': isLoading }"
                    >
                        <VehicleCard
                            v-for="vehicle in vehicles.data"
                            :key="vehicle.id"
                            :vehicle="vehicle"
                            :base-path="inventoryPath"
                        />
                    </div>

                    <div v-else class="empty-state">
                        <div class="empty-state-icon">
                            <Icon :name="activeFilters.length ? 'search' : 'car'" />
                        </div>
                        <div>
                            <p class="eyebrow">{{ activeFilters.length ? 'No exact match found' : 'Need help finding a vehicle?' }}</p>
                            <h2>{{ activeFilters.length ? 'Let’s widen your vehicle search.' : 'Tell us what you are looking for.' }}</h2>
                            <p>
                                {{
                                    activeFilters.length
                                        ? 'Try clearing one or more filters, adjusting your maximum price, or searching across all makes and body styles.'
                                        : 'Call or message our team with the body style, budget, or features you need.'
                                }}
                            </p>
                            <div class="empty-state-actions">
                                <button v-if="activeFilters.length" type="button" class="btn-primary" @click="reset">
                                    <span>Clear all filters</span>
                                    <Icon name="arrow-right" />
                                </button>
                                <button
                                    v-if="openContactModal"
                                    type="button"
                                    :class="activeFilters.length ? 'btn-secondary' : 'btn-primary'"
                                    @click="openContactModal({ source: activeFilters.length ? 'inventory' : 'inventory_empty' })"
                                >
                                    <span>Ask our team</span>
                                    <Icon name="arrow-right" />
                                </button>
                                <Link v-else href="/contact" :class="activeFilters.length ? 'btn-secondary' : 'btn-primary'">
                                    <span>Ask our team</span>
                                    <Icon name="arrow-right" />
                                </Link>
                                <a :href="`tel:${site.phone_tel}`" class="btn-secondary" data-track-source="inventory_empty">
                                    <Icon name="phone" />
                                    <span>Call {{ site.phone }}</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    <nav
                        v-if="vehicles.links?.length > 3"
                        class="inventory-pagination"
                        aria-label="Inventory pagination"
                    >
                        <component
                            :is="link.url ? Link : 'span'"
                            v-for="(link, index) in vehicles.links"
                            :key="index"
                            :href="link.url || undefined"
                            :aria-current="link.active ? 'page' : undefined"
                            :aria-disabled="!link.url || undefined"
                            class="pagination-link"
                            :class="{ 'is-active': link.active, 'is-disabled': !link.url }"
                        >
                            <span v-html="link.label"></span>
                        </component>
                    </nav>

                    <p class="inventory-disclaimer">
                        Please confirm availability, pricing, and vehicle details with our team at {{ site.phone }} before visiting {{ site.address }}. Direct Purchase Only - Full Payment Required at Time of Sale.
                    </p>
                </div>
            </div>
        </div>
    </section>

</template>
