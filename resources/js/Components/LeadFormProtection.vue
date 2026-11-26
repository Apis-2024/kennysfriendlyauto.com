<script setup>
defineProps({ form: { type: Object, required: true } });
</script>

<template>
    <label class="hidden" aria-hidden="true">Leave this empty<input v-model="form.website" name="website" tabindex="-1" autocomplete="off"></label>
    <p v-if="(form.errors.submission || form.errors.submission_id || form.errors.website || form.errors.vehicle_id || form.errors.source)" role="alert" class="form-error">{{ form.errors.submission || form.errors.submission_id || form.errors.website || form.errors.vehicle_id || form.errors.source }}</p>
</template>
