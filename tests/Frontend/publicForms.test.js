import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import { parse, compileScript } from '@vue/compiler-sfc';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';

const require = createRequire(import.meta.url);
const vueUrl = pathToFileURL(require.resolve('vue/dist/vue.runtime.esm-bundler.js')).href;

for (const [name, submitLabel] of [['ContactForm', 'Send message'], ['TradeInForm', 'Submit trade-in request']]) {
    test(`${name} renders usable fields and configured identity without runtime errors`, async () => {
        const { descriptor } = parse(readFileSync(new URL(`../../resources/js/Components/${name}.vue`, import.meta.url), 'utf8'));
        const { content } = compileScript(descriptor, { id: name, inlineTemplate: true });
        const code = content.replace(/^import .* from ['"]([^'"]+)['"];?$/gm, (line, source) => {
            if (source === 'vue') return line.replace(/['"]vue['"]/, JSON.stringify(vueUrl));
            if (source === '@inertiajs/vue3') return `const usePage = () => ({props: {site: {name: "Kenny's Friendly Services"}}});`;
            if (line.includes('formatUsPhoneInput')) return 'const formatUsPhoneInput = () => {};';
            if (line.includes('useLeadForm')) return 'const useLeadForm = fields => ({...fields, errors: {}, processing: false});';
            return `const ${line.match(/^import (\w+)/)[1]} = {render: () => null};`;
        });
        const { default: component } = await import('data:text/javascript;base64,' + Buffer.from(code).toString('base64'));
        const html = await renderToString(createSSRApp(component));
        assert.match(html, /First name/);
        assert.match(html, /Phone/);
        assert.match(html, /Email/);
        assert.ok(html.includes(submitLabel));
        assert.match(html, /Kenny/);
        assert.doesNotMatch(html, /Selective Wheels/);
    });
}
