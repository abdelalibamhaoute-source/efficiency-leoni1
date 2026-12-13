import React, { useState } from 'react';
import ConfirmDialog from './ConfirmDialog';

/**
 * Bouton qui demande confirmation dans une fenêtre de l'interface avant d'agir.
 * ariaLabel : nom accessible, indispensable quand le bouton ne contient qu'une icône.
 */
export default function ConfirmButton({
    children,
    onConfirm,
    className = 'btn btn-danger btn-sm',
    confirmMessage = 'Confirmer cette action ?',
    ariaLabel,
    disabled = false,
    type = 'button',
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type={type}
                className={className}
                onClick={() => setOpen(true)}
                disabled={disabled}
                aria-label={ariaLabel}
            >
                {children}
            </button>

            <ConfirmDialog
                open={open}
                message={confirmMessage}
                danger
                onCancel={() => setOpen(false)}
                onConfirm={() => {
                    setOpen(false);
                    onConfirm();
                }}
            />
        </>
    );
}
