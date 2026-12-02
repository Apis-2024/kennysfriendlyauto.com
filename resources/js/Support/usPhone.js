export const formatUsPhoneValue = (rawValue) => {
    const raw = String(rawValue ?? '');
    const rawDigits = raw.replace(/\D/g, '');
    const hasCountryCode = raw.trimStart().startsWith('+1') || (rawDigits.length >= 11 && rawDigits.startsWith('1'));
    const nationalDigits = hasCountryCode && rawDigits.startsWith('1') ? rawDigits.slice(1) : rawDigits;
    const local = nationalDigits.slice(0, 10);

    if (!local) return '';
    if (local.length <= 3) return `+1 (${local}`;
    if (local.length <= 6) return `+1 (${local.slice(0, 3)}) ${local.slice(3)}`;

    return `+1 (${local.slice(0, 3)}) ${local.slice(3, 6)}-${local.slice(6)}`;
};

export const formatUsPhoneInput = (event, form) => {
    const input = event.target;
    const raw = String(input.value ?? '');
    const caret = input.selectionStart ?? raw.length;
    const rawDigits = raw.replace(/\D/g, '');
    const hasCountryCode = raw.trimStart().startsWith('+1') || (rawDigits.length >= 11 && rawDigits.startsWith('1'));
    const nationalDigits = hasCountryCode && rawDigits.startsWith('1') ? rawDigits.slice(1) : rawDigits;
    const local = nationalDigits.slice(0, 10);
    const formatted = formatUsPhoneValue(raw);

    let digitsBeforeCaret = raw.slice(0, caret).replace(/\D/g, '').length;
    if (hasCountryCode && raw.slice(0, caret).replace(/\D/g, '').startsWith('1')) digitsBeforeCaret--;
    digitsBeforeCaret = Math.max(0, Math.min(digitsBeforeCaret, local.length));
    const caretPosition = digitsBeforeCaret <= 3 ? 4 + digitsBeforeCaret : digitsBeforeCaret <= 6 ? 9 + digitsBeforeCaret - 3 : 13 + digitsBeforeCaret - 6;

    if (form) form.phone = formatted;
    input.value = formatted;

    if (typeof globalThis.requestAnimationFrame === 'function' && typeof input.setSelectionRange === 'function') {
        globalThis.requestAnimationFrame(() =>
            input.setSelectionRange(Math.min(caretPosition, formatted.length), Math.min(caretPosition, formatted.length)),
        );
    }

    return formatted;
};
