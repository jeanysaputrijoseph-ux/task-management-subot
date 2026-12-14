<dialog class="dialog task-confirm-dialog" id="branch-status-confirm-dialog" aria-labelledby="branch-status-confirm-title">
    <form method="dialog">
        <div class="dialog__header">
            <div class="task-confirm-dialog__heading">
                <span class="material-symbols-outlined task-confirm-dialog__icon" aria-hidden="true">warning</span>
                <div>
                    <span class="dialog__eyebrow">KONFIRMASI</span>
                    <h2 id="branch-status-confirm-title">Ubah status cabang?</h2>
                </div>
            </div>
        </div>
        <p id="branch-status-confirm-message"></p>
        <div class="dialog__footer">
            <button class="button button--outline-neutral" value="cancel">Batal</button>
            <button class="button button--danger" type="button" data-confirm-branch-status>Ya, Nonaktifkan</button>
        </div>
    </form>
</dialog>
