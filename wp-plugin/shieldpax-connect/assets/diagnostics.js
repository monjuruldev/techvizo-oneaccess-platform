(() => {
    const panel = document.getElementById('sp-diagnostics');
    if (!panel) return;

    const button = panel.querySelector('button');
    const view = panel.querySelector('#sp-diagnostic-progress');
    const bar = view.querySelector('progress');
    const percent = view.querySelector('output');
    const message = view.querySelector('[role=status]');

    button.addEventListener('click', async () => {
        button.disabled = true;
        view.hidden = false;
        bar.value = 0;
        percent.textContent = '0%';
        message.textContent = 'Checking the live connection…';
        try {
            const response = await fetch(panel.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                body: new URLSearchParams({ action: 'shieldpax_diagnostics', nonce: panel.dataset.nonce }),
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result?.data?.message || 'WordPress did not complete the diagnostic request.');
            }
            bar.value = result.data.progress;
            percent.textContent = result.data.progress + '%';
            message.textContent = result.data.message;
        } catch (error) {
            message.textContent = error.message || 'The connection check stopped.';
        } finally {
            button.disabled = false;
        }
    });
})();
