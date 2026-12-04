(() => {
    const serviceSelect = document.querySelector('#service-id');
    const depositTargets = [...document.querySelectorAll('[data-booking-deposit]')];
    if (!serviceSelect || depositTargets.length === 0) return;

    const depositPercent = Number(serviceSelect.dataset.depositPercent || 30);
    const updateDeposit = () => {
        const selected = serviceSelect.options[serviceSelect.selectedIndex];
        const price = Number(selected?.dataset.price || 0);
        const deposit = Math.round((price * depositPercent + Number.EPSILON) * 100) / 100;
        const formatted = new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' }).format(deposit);
        depositTargets.forEach((target) => { target.textContent = formatted; });
    };

    serviceSelect.addEventListener('change', updateDeposit);
    updateDeposit();
})();
