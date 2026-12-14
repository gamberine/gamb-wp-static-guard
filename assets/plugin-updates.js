(function () {
    'use strict';
    document.querySelectorAll('[data-gamb-check-release]').forEach(function (button) {
        var status = button.parentNode.querySelector('[data-gamb-release-status]');
        if (!status) return;
        button.addEventListener('click', async function () {
            if (button.getAttribute('aria-disabled') === 'true') return;
            button.setAttribute('aria-disabled', 'true');
            status.textContent = 'Consultando…';
            var controller = new AbortController();
            var timer = setTimeout(function () { controller.abort(); }, 20000);
            try {
                var endpoint = button.dataset.ajaxUrl || window.ajaxurl;
                if (!endpoint) throw new Error();
                var response = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: new URLSearchParams({
                        action: 'gamb_static_guard_check_release',
                        nonce: button.dataset.nonce
                    }),
                    signal: controller.signal
                });
                var result = await response.json();
                if (!result.data || typeof result.data.message !== 'string') throw new Error();
                status.textContent = result.data.message;
                if (response.ok && result.success && result.data.update_url) {
                    var update = document.createElement('a');
                    update.href = result.data.update_url;
                    update.textContent = 'Atualizar agora';
                    status.append(document.createTextNode(' '), update);
                }
            } catch (error) {
                status.textContent = 'Não foi possível concluir a consulta. Tente novamente.';
            } finally {
                clearTimeout(timer);
                button.removeAttribute('aria-disabled');
            }
        });
    });
}());
