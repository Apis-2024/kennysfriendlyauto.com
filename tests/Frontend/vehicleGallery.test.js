import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import { parse, compileScript } from '@vue/compiler-sfc';
import { createRenderer, markRaw, nextTick } from 'vue';

const require = createRequire(import.meta.url);
const vueUrl = pathToFileURL(require.resolve('vue/dist/vue.runtime.esm-bundler.js')).href;
const compile = (path, replacements = {}) => {
    const { descriptor } = parse(readFileSync(new URL(path, import.meta.url), 'utf8'));
    const { content } = compileScript(descriptor, { id: path, inlineTemplate: true });
    const code = content.replace(/^import .* from ['"]([^'"]+)['"];?$/gm, (line, source) => {
        if (source === 'vue') return line.replace(/['"]vue['"]/, JSON.stringify(vueUrl));
        if (replacements[source]) return replacements[source];
        if (source === '@inertiajs/vue3') return 'const Link = "a"; const usePage = () => ({ props: { site: {} } });';
        if (source.includes('metaTracking')) return 'const trackVehicleView = () => {};';
        if (source.includes('dealerSchema')) return 'const dealerSchema = () => ({});';
        return `const ${line.match(/^import (\w+)/)[1]} = { render: () => null };`;
    });
    return 'data:text/javascript;base64,' + Buffer.from(code).toString('base64');
};

const makeNode = (tag, text = '') => markRaw({ tag, text, props: {}, children: [], parent: null, querySelector: () => null });
const renderer = createRenderer({
    createElement: makeNode,
    createText: text => makeNode('#text', text),
    createComment: text => makeNode('#comment', text),
    setText: (node, text) => node.text = text,
    setElementText: (node, text) => { node.text = text; node.children = []; },
    patchProp: (node, key, old, value) => node.props[key] = value,
    parentNode: node => node.parent,
    nextSibling: node => node.parent?.children[node.parent.children.indexOf(node) + 1] || null,
    insert(node, parent, anchor = null) {
        if (node.parent) node.parent.children.splice(node.parent.children.indexOf(node), 1);
        node.parent = parent;
        const index = anchor ? parent.children.indexOf(anchor) : -1;
        if (index < 0) parent.children.push(node); else parent.children.splice(index, 0, node);
    },
    remove(node) { node.parent.children.splice(node.parent.children.indexOf(node), 1); node.parent = null; },
});
const all = node => [node, ...node.children.flatMap(all)];
const url = (size, index) => `/storage/vehicles/car/${size}/${index}.webp`;

test('slow and out-of-order photo loads show the selected preview immediately and preload only medium neighbors', async (t) => {
    const preloads = [];
    const globals = { window: globalThis.window, document: globalThis.document, Image: globalThis.Image };
    globalThis.window = { addEventListener() {}, removeEventListener() {} };
    globalThis.document = { body: { style: {} }, activeElement: null };
    globalThis.Image = class { set src(value) { preloads.push(value); } };
    let app;
    t.after(() => {
        app?.unmount();
        for (const [key, value] of Object.entries(globals)) {
            if (value === undefined) delete globalThis[key]; else globalThis[key] = value;
        }
    });

    const progressiveUrl = compile('../../resources/js/Components/ProgressiveVehicleImage.vue');
    const pageUrl = compile('../../resources/js/Pages/Inventory/Show.vue', {
        '@/Components/ProgressiveVehicleImage.vue': `import ProgressiveVehicleImage from ${JSON.stringify(progressiveUrl)};`,
    });
    const { default: page } = await import(pageUrl);
    const root = makeNode('root');
    app = renderer.createApp(page, { vehicle: {
        id: 1, name: 'Test car', main_image: url('large', 1),
        main_image_thumb: url('thumb', 1), main_image_medium: url('medium', 1),
        images: [1, 2, 3, 4].map(index => ({ url: url('large', index), thumb_url: url('thumb', index), medium_url: url('medium', index) })),
    } });
    app.provide('openContactModal', () => {});
    app.mount(root);
    const images = () => all(root).filter(node => node.tag === 'img');
    const click = async label => {
        all(root).find(node => node.props['aria-label'] === label).props.onClick();
        await nextTick();
    };
    const load = async image => { image.props.onLoad({ currentTarget: image }); await nextTick(); };

    assert.deepEqual(preloads, [url('medium', 2), url('medium', 4)]);
    await load(images()[1]);
    assert.match(images()[1].props.class, /opacity-100/);

    await click('View image 2');
    assert.equal(images()[0].props.src, url('thumb', 2));
    assert.equal(images()[1].props.src, url('medium', 2));
    assert.match(images()[1].props.class, /opacity-0/);
    const delayedImage = images()[1];
    await click('View image 3');
    await load(delayedImage);
    assert.equal(images()[0].props.src, url('thumb', 3));
    assert.equal(images()[1].props.src, url('medium', 3));
    assert.match(images()[1].props.class, /opacity-0/);
    await load(images()[1]);
    assert.match(images()[1].props.class, /opacity-100/);
    assert.ok(preloads.every(src => src.includes('/medium/')));
    assert.equal(new Set(preloads).size, preloads.length);
    assert.ok(images().every(image => !image.props.src.includes('/large/')));

    await click('Open vehicle photo gallery');
    assert.equal(images().at(-2).props.src, url('medium', 3));
    assert.equal(images().at(-1).props.src, url('large', 3));
    assert.match(images().at(-1).props.class, /opacity-0/);
    await load(images().at(-1));
    assert.match(images().at(-1).props.class, /opacity-100/);
    await click('Close gallery');
    assert.ok(images().every(image => !image.props.src.includes('/large/')));
});
