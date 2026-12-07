import './bootstrap';

document.querySelectorAll('.alert-error').forEach((alert) => {
    if (alert.querySelector('[data-alert-close]')) return;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn btn-ghost btn-sm';
    close.setAttribute('aria-label', 'Tutup pesan');
    close.dataset.alertClose = 'true';
    close.textContent = '×';
    close.addEventListener('click', () => alert.remove());
    alert.append(close);
});
