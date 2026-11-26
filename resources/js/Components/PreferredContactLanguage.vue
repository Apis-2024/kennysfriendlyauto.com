<script setup>
defineProps({ form: { type: Object, required: true } });
</script>

<template>
    <label class="block">
        <span class="form-label">Preferred contact language *</span>
        <select v-model="form.preferred_contact_language" name="preferred_contact_language" required class="form-select-dark">
            <option disabled value="">Select a language</option>
            <option value="English">English</option>
            <option value="Español">Español</option>
        </select>
        <p v-if="form.errors.preferred_contact_language" class="form-error">{{ form.errors.preferred_contact_language }}</p>
    </label>
</template>
