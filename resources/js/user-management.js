const root = document.querySelector('[data-user-management]');

if (root) {
    const userFormDialog = document.querySelector('#user-form-dialog');
    const confirmDialog = document.querySelector('#user-confirm-dialog');
    const confirmForm = document.querySelector('#user-confirm-form');
    const confirmMethod = document.querySelector('#user-confirm-method');

    if (root.dataset.openForm === 'true') {
        userFormDialog?.showModal();
    }

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const trigger = target?.closest('[data-action="open-user-form"]');

        if (trigger && userFormDialog && !userFormDialog.open) {
            userFormDialog.showModal();
            return;
        }

        const actionButton = target?.closest('[data-action="confirm-user-action"]');
        if (!actionButton || !confirmDialog || !confirmForm || !confirmMethod) {
            return;
        }

        const action = actionButton.dataset.actionKind;
        const name = actionButton.dataset.userName;
        const isDelete = action === 'delete';

        confirmForm.action = actionButton.dataset.url;
        confirmMethod.value = actionButton.dataset.method;
        document.querySelector('#user-confirm-title').textContent = isDelete
            ? 'Delete user?'
            : `${action === 'activate' ? 'Activate' : 'Deactivate'} user?`;
        document.querySelector('#user-confirm-message').textContent = isDelete
            ? `Delete ${name}? The account will be archived and historical records will be retained.`
            : `${action === 'activate' ? 'Activate' : 'Deactivate'} ${name}'s account?`;
        confirmForm.querySelector('[type="submit"]').textContent = isDelete ? 'Delete User' : `${action === 'activate' ? 'Activate' : 'Deactivate'} User`;
        confirmDialog.showModal();
    });

    document.querySelectorAll('.users-form, #user-confirm-form').forEach((form) => {
        form.addEventListener('submit', () => {
            const submitButton = form.querySelector('[type="submit"]');
            if (!submitButton) {
                return;
            }

            submitButton.disabled = true;
            const loadingLabel = submitButton.dataset.loadingLabel;
            if (loadingLabel) {
                submitButton.textContent = loadingLabel;
            }
        });
    });
}
