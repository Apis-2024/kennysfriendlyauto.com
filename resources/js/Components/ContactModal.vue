<script setup>
import { formatUsPhoneInput } from '@/Composables/useLeadForm';
import NoFinancingNotice from '@/Components/NoFinancingNotice.vue';
import {nextTick, onBeforeUnmount, ref, watch} from 'vue';
import {usePage} from '@inertiajs/vue3';
import {useLeadForm, newSubmissionId} from '@/Composables/useLeadForm';
import {computed} from 'vue';
import Icon from '@/Components/Icon.vue';
import LeadFormProtection from '@/Components/LeadFormProtection.vue';
import PreferredContactLanguage from '@/Components/PreferredContactLanguage.vue';

const props = defineProps({open: Boolean, context: {type: Object, default: () => ({})}});
const site = computed(() => usePage().props.site || {});
const emit = defineEmits(['close']);
const dialog = ref(null);
const closeButton = ref(null);
const successHeading = ref(null);
const previousFocus = ref(null);
const success = ref(false);
const form = useLeadForm({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    message: '',
    vehicle_id: null,
    source: 'contact',
    subject: ''
});
const close = () => emit('close');
const hasDraft = computed(() => ['first_name', 'last_name', 'email', 'phone', 'message'].some((key) => Boolean(form[key])));
const closeBackdrop = () => { if (!hasDraft.value && !form.processing) close(); };
let draftContext = null;
const focusable = () => [...(dialog.value?.querySelectorAll('button, input, select, textarea, [href]') || [])].filter((node) => !node.disabled && node.tabIndex >= 0 && node.getClientRects().length);
const keydown = (event) => {
    if (!props.open) return;
    if (event.key === 'Escape' && !form.processing) {
        event.preventDefault();
        close();
    }
    if (event.key === 'Tab') {
        const items = focusable();
        if (items.length && event.shiftKey && document.activeElement === items[0]) {
            event.preventDefault();
            items.at(-1).focus();
        } else if (items.length && !event.shiftKey && document.activeElement === items.at(-1)) {
            event.preventDefault();
            items[0].focus();
        }
    }
};
watch(() => [props.open, props.context], async ([open]) => {
    if (open) {
        previousFocus.value = document.activeElement;
        success.value = false;
        const contextKey = `${props.context?.vehicle?.id || ''}:${props.context?.subject || ''}`;
        if (contextKey !== draftContext) {
            form.reset();
            form.submission_id = newSubmissionId();
            form.clearErrors();
            draftContext = contextKey;
        }
        form.vehicle_id = props.context?.vehicle?.id || null;
        form.subject = props.context?.subject || '';
        form.source = props.context?.source || 'contact';
        document.body.style.overflow = 'hidden';
        await nextTick();
        closeButton.value?.focus();
    } else {
        document.body.style.overflow = '';
        previousFocus.value?.focus?.();
    }
}, {deep: true});
const submit = () => form.post('/contact', {
    preserveScroll: true, onSuccess: async () => {
        success.value = true;
        draftContext = null;
        await nextTick();
        successHeading.value?.focus();
    }
});
onBeforeUnmount(() => {
    document.body.style.overflow = '';
});
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="contact-modal-backdrop" @click.self="closeBackdrop" @keydown="keydown">
            <section ref="dialog" class="contact-modal" role="dialog" aria-modal="true"
                     aria-labelledby="contact-modal-title">
                <header class="flex items-start justify-between gap-4 border-b border-border p-5 sm:p-7">
                    <div><p class="eyebrow">
                        {{ context.vehicle ? 'Vehicle inquiry' : `${site.name} · ${site.city}, ${site.state}` }}</p>
                        <h2 id="contact-modal-title" class="mt-2 text-2xl font-bold">
                            {{ context.vehicle ? 'Ask About This Vehicle' : (context.subject || 'Contact Us') }}</h2>
                        <p v-if="context.vehicle" class="mt-2 text-sm text-text-muted">Interested in:
                            {{ context.vehicle.name }}</p>
                        <p v-if="context.vehicle?.stock_number" class="mt-1 text-sm font-semibold">Stock # {{ context.vehicle.stock_number }}</p></div>
                    <button ref="closeButton" :disabled="form.processing" type="button" class="icon-close shrink-0" aria-label="Close contact form"
                            @click="close">×
                    </button>
                </header>
                <form class="grid gap-4 p-5 sm:p-7" @submit.prevent="submit">
                    <div v-if="success" class="py-2" role="status">
                        <p class="eyebrow">Request received</p>
                        <h3 ref="successHeading" tabindex="-1" class="mt-2 text-xl font-bold">Thanks for reaching out.</h3>
                        <p class="mt-2 text-sm leading-6 text-text-muted">Our team will review your message and contact you soon.</p>
                    </div>
                    <template v-else>
                    <div v-if="context.vehicle?.main_image" class="flex items-center gap-4 rounded-lg bg-surface-muted p-3">
                        <img :src="context.vehicle.main_image" :alt="context.vehicle.name" width="96" height="64" class="h-16 w-24 rounded object-cover">
                        <p class="text-sm font-semibold">{{ context.vehicle.year }} {{ context.vehicle.make }} {{ context.vehicle.model }}</p>
                    </div>
                    <LeadFormProtection :form="form"/><NoFinancingNotice class="my-5" />
                    <div class="grid gap-4 sm:grid-cols-2"><label><span class="form-label">First name *</span><input
                        v-model="form.first_name" required autocomplete="given-name" class="form-input-dark">
                        <p v-if="form.errors.first_name" class="form-error">{{ form.errors.first_name }}</p>
                    </label><label><span class="form-label">Last name</span><input v-model="form.last_name"
                                                                                   autocomplete="family-name"
                                                                                   class="form-input-dark">
                        <p v-if="form.errors.last_name" class="form-error">{{ form.errors.last_name }}</p>
                    </label><label><span class="form-label">Phone *</span><input v-model="form.phone" required
                        placeholder="+1 (555) 123-4567" maxlength="17" @input="formatUsPhoneInput($event, form)" inputmode="tel"
                                                                                 type="tel" autocomplete="tel"
                                                                                 class="form-input-dark">
                        <p v-if="form.errors.phone" class="form-error">{{ form.errors.phone }}</p></label><label><span
                        class="form-label">Email *</span><input v-model="form.email" required type="email" autocomplete="email"
                                                              class="form-input-dark">
                        <p v-if="form.errors.email" class="form-error">{{ form.errors.email }}</p></label></div>
                    <PreferredContactLanguage :form="form" />
                    <label><span class="form-label">How can we help?</span><textarea v-model="form.message" rows="4" maxlength="5000"
                                                                                     class="form-input-dark"/>
                        <p v-if="form.errors.message" class="form-error">{{ form.errors.message }}</p></label>
                    <button class="btn-primary w-full" :disabled="form.processing">
                        {{ form.processing ? 'Sending…' : 'Send message' }}
                        <Icon name="send"/>
                    </button>
                    <p class="text-center text-xs leading-5 text-text-muted">How we handle your information: <a
                        href="/privacy-policy" target="_blank" rel="noopener"
                        class="font-semibold text-ink underline underline-offset-4">Privacy Policy</a>.</p>
                    <a :href="`tel:${site.phone_tel}`" class="text-center text-sm font-semibold text-ink">Or call
                        {{ site.phone }}</a>
                    </template>
                </form>
            </section>
        </div>
    </Teleport>
</template>
