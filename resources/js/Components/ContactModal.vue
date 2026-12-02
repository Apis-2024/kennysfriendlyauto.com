<script setup>
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import { useLeadForm, formatUsPhoneInput, newSubmissionId } from '@/Composables/useLeadForm';
import LeadFormProtection from '@/Components/LeadFormProtection.vue';
import { normalizeContactLeadSource } from '@/Support/contactLeadSources';

const props = defineProps({ open: Boolean, context: { type: Object, default: () => ({}) } });
const site = computed(() => usePage().props.site || {});
const emit = defineEmits(['close']);
const id = useId();
const dialog = ref(null);
const closeButton = ref(null);
const previousFocus = ref(null);
const success = ref(false);
const form = useLeadForm({ preferred_contact_language: '',  first_name: '', last_name: '', email: '', phone: '', message: '', vehicle_id: null, source: 'contact' });
const close = () => emit('close');
const focusable = () => [...(dialog.value?.querySelectorAll('button:not([disabled]), input:not([tabindex="-1"]), select, textarea, [href]') || [])].filter((node) => !node.disabled);
const keydown = (event) => {
    if (!props.open) return;
    if (event.key === 'Escape') { event.preventDefault(); close(); }
    if (event.key === 'Tab') {
        const items = focusable();
        if (items.length && event.shiftKey && document.activeElement === items[0]) { event.preventDefault(); items.at(-1).focus(); }
        else if (items.length && !event.shiftKey && document.activeElement === items.at(-1)) { event.preventDefault(); items[0].focus(); }
    }
};
watch(() => [props.open, props.context], async ([open]) => {
    if (open) {
        previousFocus.value = document.activeElement;
        if (success.value || form.vehicle_id !== (props.context?.vehicle?.id || null)) {
            form.reset();
            form.submission_id = newSubmissionId();
            form.defaults('submission_id', form.submission_id);
        }
        success.value = false;
        form.clearErrors();
        form.vehicle_id = props.context?.vehicle?.id || null;
        form.source = normalizeContactLeadSource(props.context?.source);
        document.body.style.overflow = 'hidden';
        await nextTick();
        closeButton.value?.focus();
    } else {
        document.body.style.overflow = '';
        previousFocus.value?.focus?.();
    }
}, { deep: true });
const submit = () => { if (form.processing || props.context?.preview) return; form.post('/contact', { preserveScroll: true, onSuccess: () => { success.value = true; } }); };
onBeforeUnmount(() => { document.body.style.overflow = ''; });
</script>

<template>
    <Teleport to="body">
        <Transition name="modal">
            <div v-if="open" class="contact-modal-backdrop" @click.self="close" @keydown="keydown">
                <section ref="dialog" class="contact-modal" role="dialog" aria-modal="true" aria-labelledby="contact-modal-title">
                    <header class="contact-modal-header">
                        <div>
                            <p class="eyebrow">{{ context.vehicle ? 'Vehicle Inquiry' : `${site.short_name} · ${site.city}, ${site.state}` }}</p>
                            <h2 id="contact-modal-title">{{ context.vehicle ? 'Ask About This Vehicle' : 'Contact Our Dealership' }}</h2>
                            <p v-if="context.vehicle" class="contact-modal-vehicle-tag">
                                <Icon name="car" />
                                <span>Vehicle: <strong>{{ context.vehicle.name }}</strong></span>
                            </p>
                        </div>
                        <button ref="closeButton" type="button" class="icon-close shrink-0" aria-label="Close contact form" @click="close">×</button>
                    </header>

                    <div v-if="success" class="contact-modal-success" role="status">
                        <div class="success-badge"><Icon name="check" /></div>
                        <p class="eyebrow">Request Received</p>
                        <h3>Thank you for contacting {{ site.short_name }}.</h3>
                        <p>Our sales team in {{ site.city }} has received your inquiry and will reach out to you in your preferred language.</p>
                        <div class="button-row">
                            <button type="button" class="btn-primary" @click="close">Done</button>
                            <a :href="`tel:${site.phone_tel}`" class="btn-secondary" data-track-source="contact_modal"><Icon name="phone" /> Call {{ site.phone }}</a>
                        </div>
                    </div>

                    <form v-else class="contact-modal-form" :aria-busy="form.processing" @submit.prevent="submit">
                        <div v-if="context.preview" class="catalog-preview-form-note" role="status">
                            Online inquiries are unavailable for this vehicle. Please call us about current availability.
                        </div>
                        <div class="direct-purchase-notice">
                            <Icon name="shield" />
                            <span>Direct Purchase Only - Full Payment Required at Time of Sale.</span>
                        </div>

                        <div class="contact-modal-grid">
                            <label>
                                <span :id="`${id}-first_name-label`" class="form-label">First name *</span>
                                <input v-model="form.first_name" :aria-labelledby="`${id}-first_name-label`" :aria-invalid="Boolean(form.errors.first_name)" :aria-describedby="form.errors.first_name ? `${id}-first_name-error` : undefined" required autocomplete="given-name" placeholder="First name" class="form-input-dark">
                                <p v-if="form.errors.first_name" :id="`${id}-first_name-error`" class="form-error">{{ form.errors.first_name }}</p>
                            </label>
                            <label>
                                <span :id="`${id}-last_name-label`" class="form-label">Last name</span>
                                <input v-model="form.last_name" :aria-labelledby="`${id}-last_name-label`" :aria-invalid="Boolean(form.errors.last_name)" :aria-describedby="form.errors.last_name ? `${id}-last_name-error` : undefined" autocomplete="family-name" placeholder="Last name" class="form-input-dark">
                                <p v-if="form.errors.last_name" :id="`${id}-last_name-error`" class="form-error">{{ form.errors.last_name }}</p>
                            </label>
                            <label>
                                <span :id="`${id}-phone-label`" class="form-label">Phone (US) *</span>
                                <input :value="form.phone" placeholder="+1 (555) 123-4567" inputmode="tel" maxlength="17" :aria-labelledby="`${id}-phone-label`" :aria-invalid="Boolean(form.errors.phone)" :aria-describedby="form.errors.phone ? `${id}-phone-error` : undefined" required type="tel" autocomplete="tel" class="form-input-dark" @input="formatUsPhoneInput($event, form)">
                                <p v-if="form.errors.phone" :id="`${id}-phone-error`" class="form-error">{{ form.errors.phone }}</p>
                            </label>
                            <label>
                                <span :id="`${id}-email-label`" class="form-label">Email *</span>
                                <input v-model="form.email" :aria-labelledby="`${id}-email-label`" :aria-invalid="Boolean(form.errors.email)" :aria-describedby="form.errors.email ? `${id}-email-error` : undefined" required type="email" autocomplete="email" placeholder="you@example.com" class="form-input-dark">
                                <p v-if="form.errors.email" :id="`${id}-email-error`" class="form-error">{{ form.errors.email }}</p>
                            </label>
                        </div>

                        <label>
                            <span class="form-label">Preferred contact language *</span>
                            <select v-model="form.preferred_contact_language" required class="form-select-dark" :aria-invalid="Boolean(form.errors.preferred_contact_language)">
                                <option disabled value="">Choose a language</option>
                                <option>English</option>
                                <option>Español</option>
                            </select>
                            <span v-if="form.errors.preferred_contact_language" class="form-error">{{ form.errors.preferred_contact_language }}</span>
                        </label>

                        <label>
                            <span :id="`${id}-message-label`" class="form-label">Message / Questions</span>
                            <textarea v-model="form.message" :aria-labelledby="`${id}-message-label`" :aria-invalid="Boolean(form.errors.message)" :aria-describedby="form.errors.message ? `${id}-message-error` : undefined" rows="3" placeholder="Ask about availability, condition, or scheduling a visit..." class="form-input-dark" />
                            <p v-if="form.errors.message" :id="`${id}-message-error`" class="form-error">{{ form.errors.message }}</p>
                        </label>

                        <LeadFormProtection :form="form" />

                        <button class="btn-primary w-full" :disabled="form.processing || context.preview">
                            <span>{{ context.preview ? 'Online Inquiry Unavailable' : (form.processing ? 'Sending Inquiry…' : 'Send Inquiry') }}</span>
                            <Icon name="send" />
                        </button>

                        <div class="contact-modal-footer">
                            <p>How we handle your information: <a href="/privacy-policy" target="_blank" rel="noopener">Privacy Policy</a>.</p>
                            <a :href="`tel:${site.phone_tel}`" class="contact-modal-call"><Icon name="phone" /> Prefer to call? {{ site.phone }}</a>
                        </div>
                    </form>
                </section>
            </div>
        </Transition>
    </Teleport>
</template>
