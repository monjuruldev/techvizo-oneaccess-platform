(() => {
    const panel = document.getElementById('sp-diagnostics');
    if (!panel) return;

    const buttons = Array.from(panel.querySelectorAll('[data-operation]'));
    const view = panel.querySelector('#sp-diagnostic-progress');
    const bar = view.querySelector('progress');
    const percent = view.querySelector('output');
    const message = view.querySelector('[role=status]');

    function show(value, text) {
        bar.value = value;
        percent.textContent = value + '%';
        message.textContent = text;
    }

    async function request(operation, run = '') {
        const response = await fetch(panel.dataset.url, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams({ action: 'shieldpax_diagnostics', nonce: panel.dataset.nonce, operation, run }),
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result?.data?.message || 'WordPress did not complete the diagnostic request.');
        }
        return result.data;
    }

    for (const button of buttons) {
        button.addEventListener('click', async () => {
            for (const control of buttons) control.disabled = true;
            view.hidden = false;
            panel.setAttribute('aria-busy', 'true');
            show(0, button.dataset.operation === 'health' ? 'Checking the live connection…' : 'Preparing full sync…');

            try {
                const start = await request(button.dataset.operation);
                show(start.progress, start.message);
                let progress = start.progress;
                while (start.run && progress < 100) {
                    const result = await request('next', start.run);
                    progress = result.progress;
                    show(progress, result.message);
                }
            } catch (error) {
                message.textContent = error.message || 'The connection check or sync stopped.';
            } finally {
                panel.removeAttribute('aria-busy');
                for (const control of buttons) control.disabled = false;
            }
        });
    }
})();
