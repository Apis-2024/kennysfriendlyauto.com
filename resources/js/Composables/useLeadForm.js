import { useForm } from '@inertiajs/vue3';

export const newSubmissionId = () => crypto.randomUUID();

export const formatUsPhoneInput = (event, form) => {
    const input = event.target;
    const raw = input.value;
    const caret = input.selectionStart ?? raw.length;
    const rawDigits = raw.replace(/\D/g, '');
    const hasCountryCode = raw.trimStart().startsWith('+1') || (rawDigits.length === 11 && rawDigits.startsWith('1'));
    const nationalDigits = hasCountryCode && rawDigits.startsWith('1') ? rawDigits.slice(1) : rawDigits;
    const local = nationalDigits.slice(0, 10);
    let formatted = '';
    if (local.length <= 3) formatted = local ? `+1 (${local}` : '';
    else if (local.length <= 6) formatted = `+1 (${local.slice(0, 3)}) ${local.slice(3)}`;
    else formatted = `+1 (${local.slice(0, 3)}) ${local.slice(3, 6)}-${local.slice(6)}`;

    let digitsBeforeCaret = raw.slice(0, caret).replace(/\D/g, '').length;
    if (hasCountryCode && raw.slice(0, caret).replace(/\D/g, '').startsWith('1')) digitsBeforeCaret--;
    digitsBeforeCaret = Math.max(0, Math.min(digitsBeforeCaret, local.length));
    const caretPosition = digitsBeforeCaret <= 3 ? 4 + digitsBeforeCaret : digitsBeforeCaret <= 6 ? 9 + digitsBeforeCaret - 3 : 13 + digitsBeforeCaret - 6;
    form.phone = formatted;
    input.value = formatted;
    requestAnimationFrame(() => input.setSelectionRange(Math.min(caretPosition, formatted.length), Math.min(caretPosition, formatted.length)));
};

export const useLeadForm = (fields) => {
    const form = useForm({ ...fields, preferred_contact_language: '', submission_id: newSubmissionId(), website: '' });
    const post = form.post.bind(form);
    form.post = (url, options = {}) => {
        if (form.processing) return;
        post(url, { ...options, onSuccess: (page) => {
            options.onSuccess?.(page);
            form.submission_id = newSubmissionId();
            form.defaults('submission_id', form.submission_id);
        } });
    };
    return form;
};
