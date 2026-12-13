import React, { useEffect, useId, useState } from 'react';
import { createPortal } from 'react-dom';

const MIN_LENGTH = 8;

/**
 * Fenêtre de changement de mot de passe (remplace window.prompt, qui affichait la saisie en clair).
 * Les mots de passe ne restent jamais en mémoire une fois la fenêtre fermée.
 */
export default function PasswordDialog({ open = false, userName = '', submitting = false, error = '', onSubmit, onCancel }) {
    const baseId = useId();
    const titleId = `${baseId}-title`;
    const passwordId = `${baseId}-password`;
    const confirmationId = `${baseId}-confirmation`;

    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [localError, setLocalError] = useState('');

    useEffect(() => {
        if (!open) {
            setPassword('');
            setConfirmation('');
            setLocalError('');
        }
    }, [open]);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const handleKeyDown = (event) => {
            if (event.key === 'Escape' && !submitting) {
                onCancel();
            }
        };

        document.addEventListener('keydown', handleKeyDown);

        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [open, submitting, onCancel]);

    if (!open) {
        return null;
    }

    const handleSubmit = (event) => {
        event.preventDefault();

        if (password.length < MIN_LENGTH) {
            setLocalError(`Le mot de passe doit contenir au moins ${MIN_LENGTH} caractères.`);
            return;
        }

        if (password !== confirmation) {
            setLocalError('Les deux mots de passe ne correspondent pas.');
            return;
        }

        setLocalError('');
        onSubmit(password);
    };

    const shownError = error || localError;

    return createPortal(
        <div className="dialog-backdrop" onClick={() => !submitting && onCancel()}>
            <div
                className="dialog-panel"
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                onClick={(event) => event.stopPropagation()}
            >
                <h2 id={titleId} className="h5 fw-bold mb-1">Changer le mot de passe</h2>
                <p className="text-muted small mb-3">Compte : {userName}</p>

                <form onSubmit={handleSubmit} noValidate>
                    <div className="mb-3">
                        <label htmlFor={passwordId} className="form-label">Nouveau mot de passe</label>
                        <input
                            id={passwordId}
                            type="password"
                            className="form-control"
                            value={password}
                            onChange={(event) => setPassword(event.target.value)}
                            autoComplete="new-password"
                            autoFocus
                        />
                    </div>

                    <div className="mb-3">
                        <label htmlFor={confirmationId} className="form-label">Confirmer le mot de passe</label>
                        <input
                            id={confirmationId}
                            type="password"
                            className="form-control"
                            value={confirmation}
                            onChange={(event) => setConfirmation(event.target.value)}
                            autoComplete="new-password"
                        />
                    </div>

                    {shownError && (
                        <div className="alert alert-danger py-2" role="alert">
                            {shownError}
                        </div>
                    )}

                    <div className="d-flex justify-content-end gap-2">
                        <button type="button" className="btn btn-outline-secondary" onClick={onCancel} disabled={submitting}>
                            Annuler
                        </button>
                        <button type="submit" className="btn btn-primary" disabled={submitting}>
                            {submitting ? 'Enregistrement…' : 'Enregistrer'}
                        </button>
                    </div>
                </form>
            </div>
        </div>,
        document.body
    );
}
