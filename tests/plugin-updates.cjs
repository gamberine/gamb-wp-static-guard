'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const status = {
    children: [],
    set textContent(value) { this.text = value; this.children = []; },
    append(...nodes) { this.children.push(...nodes); }
};
const attrs = {};
const button = {
    dataset: { nonce: 'test-nonce' },
    parentNode: { querySelector: () => status },
    addEventListener(type, listener) { this.click = listener; },
    getAttribute: name => attrs[name],
    setAttribute: (name, value) => { attrs[name] = value; },
    removeAttribute: name => { delete attrs[name]; }
};
let pending, requests = 0;
const document = {
    querySelectorAll: () => [button],
    createElement: () => ({}),
    createTextNode: value => value
};
vm.runInNewContext(fs.readFileSync('assets/plugin-updates.js', 'utf8'), {
    document, window: { ajaxurl: '/wp-admin/admin-ajax.php' },
    fetch: (url, options) => {
        requests++;
        assert.equal(url, '/wp-admin/admin-ajax.php');
        assert.equal(options.method, 'POST');
        assert.equal(options.body.get('nonce'), 'test-nonce');
        return new Promise((resolve, reject) => { pending = {resolve, reject}; });
    },
    setTimeout, clearTimeout, AbortController, URLSearchParams
});

(async () => {
    const checking = button.click();
    assert.match(status.text, /Consultando/);
    await button.click();
    assert.equal(requests, 1, 'Não repetir enquanto houver consulta pendente');
    pending.resolve({ok:true, json:async () => ({success:true, data:{message:'Versão 5.6.8 disponível.', update_url:'/wp-admin/update.php'}})});
    await checking;
    assert.equal(status.children[1].textContent, 'Atualizar agora');
    assert.equal(status.children[1].href, '/wp-admin/update.php');
    assert.equal(requests, 1, 'Não iniciar a atualização automaticamente');

    const unavailable = button.click();
    pending.resolve({ok:false, json:async () => ({success:false, data:{message:'GitHub indisponível.'}})});
    await unavailable;
    assert.equal(status.text, 'GitHub indisponível.');
    assert.equal(status.children.length, 0);
    assert.equal(attrs['aria-disabled'], undefined);

    const disconnected = button.click();
    pending.reject(new Error('offline'));
    await disconnected;
    assert.match(status.text, /Tente novamente/);
    assert.equal(attrs['aria-disabled'], undefined);
    console.log('Interface da linha de atualizações: OK');
})().catch(error => { console.error(error); process.exitCode = 1; });
