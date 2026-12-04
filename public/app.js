(() => {
    const confirmedForms = new WeakSet();
    let pendingSubmission = null;
    let returnFocus = null;
    let alertMode = false;

    const dialog = document.createElement('dialog');
    dialog.className = 'action-dialog';
    dialog.setAttribute('aria-labelledby', 'action-dialog-title');
    dialog.innerHTML = `
        <section class="action-dialog-card">
            <button class="action-dialog-close" type="button" aria-label="Close dialog">Close</button>
            <span class="action-dialog-mark" aria-hidden="true">CC</span>
            <p class="eyebrow action-dialog-eyebrow">CONFIRM ACTION</p>
            <h2 id="action-dialog-title"></h2>
            <p class="action-dialog-message"></p>
            <div class="action-dialog-detail" hidden></div>
            <div class="action-dialog-actions">
                <button class="action-dialog-cancel" type="button">Go back</button>
                <button class="action-dialog-confirm" type="button">Continue</button>
            </div>
        </section>`;
    document.body.append(dialog);

    const title = dialog.querySelector('#action-dialog-title');
    const message = dialog.querySelector('.action-dialog-message');
    const eyebrow = dialog.querySelector('.action-dialog-eyebrow');
    const detail = dialog.querySelector('.action-dialog-detail');
    const confirmButton = dialog.querySelector('.action-dialog-confirm');
    const cancelButton = dialog.querySelector('.action-dialog-cancel');
    const dialogMark = dialog.querySelector('.action-dialog-mark');

    const closeDialog = () => {
        if (dialog.open) dialog.close();
    };

    const restoreDialogState = () => {
        const target = returnFocus;
        returnFocus = null;
        pendingSubmission = null;
        alertMode = false;
        dialog.classList.remove('is-alert');
        dialogMark.textContent = 'CC';
        cancelButton.hidden = false;
        if (target instanceof HTMLElement && target.isConnected && !target.disabled) target.focus();
    };

    dialog.addEventListener('close', restoreDialogState);
    dialog.querySelector('.action-dialog-close').addEventListener('click', closeDialog);
    cancelButton.addEventListener('click', closeDialog);
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) closeDialog();
    });

    confirmButton.addEventListener('click', () => {
        if (alertMode) {
            closeDialog();
            return;
        }
        if (!pendingSubmission) return;
        const { form, submitter } = pendingSubmission;
        pendingSubmission = null;
        returnFocus = submitter || form;
        confirmedForms.add(form);
        closeDialog();
        if (submitter instanceof HTMLButtonElement) form.requestSubmit(submitter);
        else form.requestSubmit();
    });

    const showConfirmation = (form, submitter) => {
        alertMode = false;
        dialog.classList.remove('is-alert');
        dialogMark.textContent = 'CC';
        cancelButton.hidden = false;

        const isPayment = form.hasAttribute('data-payment-confirm');
        const action = (form.getAttribute('action') || '').split('?')[0];
        const titleText = isPayment
            ? 'Review your demo deposit'
            : (form.dataset.confirmTitle || 'Please confirm this action');
        const messageText = isPayment
            ? 'This is a local payment simulation. No real money will be transferred or payment details collected.'
            : (form.dataset.confirm || 'Continue with this action?');

        title.textContent = titleText;
        message.textContent = messageText;
        eyebrow.textContent = isPayment ? 'FINAL PAYMENT CHECK' : 'CONFIRM ACTION';
        confirmButton.textContent = isPayment
            ? 'Confirm demo payment'
            : (form.dataset.confirmLabel || 'Confirm');
        cancelButton.textContent = isPayment ? 'Review details' : 'Go back';
        dialog.classList.toggle('is-danger', form.dataset.confirmTone === 'danger' || action.endsWith('cancel_booking.php'));
        dialog.classList.toggle('is-payment', isPayment);
        detail.replaceChildren();
        detail.hidden = !isPayment;

        if (isPayment) {
            const selected = form.querySelector('input[name="payment_method"]:checked');
            const method = selected?.value === 'demo_card' ? 'Demo card' : 'Demo wallet';
            const amount = Number(form.dataset.amount || 0);
            const formatted = new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' }).format(amount);
            const label = document.createElement('span');
            label.textContent = `${method} · DUE NOW`;
            const total = document.createElement('strong');
            total.textContent = formatted;
            const note = document.createElement('small');
            note.textContent = 'No bank, card, or wallet is connected.';
            detail.append(label, total, note);
        }

        pendingSubmission = { form, submitter };
        returnFocus = submitter || form;
        if (typeof dialog.showModal !== 'function') {
            const confirmed = window.confirm(`${titleText}\n\n${messageText}`);
            if (confirmed) {
                confirmedForms.add(form);
                if (submitter instanceof HTMLButtonElement) form.requestSubmit(submitter);
                else form.requestSubmit();
            }
            pendingSubmission = null;
            returnFocus = null;
            return;
        }
        dialog.showModal();
        cancelButton.focus();
    };

    const availabilityNotice = document.querySelector('[data-availability-popup]');
    if (availabilityNotice) {
        title.textContent = 'This barber or time is not available';
        message.textContent = availabilityNotice.textContent.trim();
        eyebrow.textContent = 'AVAILABILITY CHECK';
        confirmButton.textContent = 'Choose another time';
        cancelButton.hidden = true;
        detail.hidden = true;
        dialog.classList.remove('is-danger', 'is-payment');
        dialog.classList.add('is-alert');
        dialogMark.textContent = '!';
        alertMode = true;
        returnFocus = document.querySelector('[data-availability-focus]');
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
            confirmButton.focus();
        } else {
            window.alert(`${title.textContent}\n\n${message.textContent}`);
            if (returnFocus instanceof HTMLElement && returnFocus.isConnected) returnFocus.focus();
            returnFocus = null;
            alertMode = false;
        }
    }

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        if (confirmedForms.has(form)) {
            confirmedForms.delete(form);
            const submitter = event.submitter;
            if (submitter instanceof HTMLButtonElement) {
                submitter.disabled = true;
                submitter.textContent = 'Please wait...';
            }
            return;
        }

        if (form.hasAttribute('data-payment-confirm') || form.hasAttribute('data-confirm')) {
            event.preventDefault();
            if (!dialog.open) showConfirmation(form, event.submitter);
        }
    });
})();