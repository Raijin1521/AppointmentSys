(() => {
    const script = document.currentScript;
    const csrfToken = script?.dataset.csrf;
    if (!csrfToken) return;

    let requestInProgress = false;
    let refreshQueued = false;

    const checkDueAppointments = async () => {
        if (requestInProgress) return;
        requestInProgress = true;
        try {
            const response = await fetch('admin_dashboard.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                body: new URLSearchParams({ action: 'auto_complete_due', csrf_token: csrfToken }),
            });
            if (!response.ok) return;
            const result = await response.json();
            if (Number(result.completed) > 0 && !refreshQueued) {
                refreshQueued = true;
                window.location.reload();
            }
        } catch (error) {
            // The next poll retries if a temporary network error occurs.
        } finally {
            requestInProgress = false;
        }
    };

    checkDueAppointments();
    window.setInterval(checkDueAppointments, 30000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') checkDueAppointments();
    });
})();
