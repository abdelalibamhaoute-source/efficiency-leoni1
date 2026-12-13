import React, { useEffect, useId } from 'react';
import { createPortal } from 'react-dom';

/**
 * Fenêtre de confirmation dans l'interface (remplace window.confirm du navigateur).
 */
export default function ConfirmDialog({
    open = false,
    title = 'Confirmation',
    message = 'Confirmer cette action ?',
    confirmLabel = 'Confirmer',
    cancelLabel = 'Annuler',
    danger = false,
    onConfirm,
    onCancel,
}) {
    const titleId = useId();

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                onCancel();
            }
        };

        document.addEventListener('keydown', handleKeyDown);

        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [open, onCancel]);

    if (!open) {
        return null;
    }

    return createPortal(
        <div className="dialog-backdrop" onClick={onCancel}>
            <div
                className="dialog-panel"
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                onClick={(event) => event.stopPropagation()}
            >
                <h2 id={titleId} className="h5 fw-bold mb-2">
                    {title}
                </h2>
                <p className="mb-4">{message}</p>

                <div className="d-flex justify-content-end gap-2">
                    <button type="button" className="btn btn-outline-secondary" onClick={onCancel} autoFocus>
                        {cancelLabel}
                    </button>
                    <button type="button" className={danger ? 'btn btn-danger' : 'btn btn-primary'} onClick={onConfirm}>
                        {confirmLabel}
                    </button>
                </div>
            </div>
        </div>,
        document.body
    );
}
