import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import PasswordDialog from './PasswordDialog';

function fill(password, confirmation) {
    fireEvent.change(screen.getByLabelText('Nouveau mot de passe'), { target: { value: password } });
    fireEvent.change(screen.getByLabelText('Confirmer le mot de passe'), { target: { value: confirmation } });
    fireEvent.click(screen.getByRole('button', { name: 'Enregistrer' }));
}

describe('PasswordDialog', () => {
    it('refuse un mot de passe trop court', () => {
        const onSubmit = vi.fn();

        render(<PasswordDialog open userName="Agent test" onSubmit={onSubmit} onCancel={() => {}} />);
        fill('court', 'court');

        expect(onSubmit).not.toHaveBeenCalled();
        expect(screen.getByRole('alert')).toHaveTextContent('au moins 8 caractères');
    });

    it('refuse deux mots de passe différents', () => {
        const onSubmit = vi.fn();

        render(<PasswordDialog open userName="Agent test" onSubmit={onSubmit} onCancel={() => {}} />);
        fill('motdepasse1', 'motdepasse2');

        expect(onSubmit).not.toHaveBeenCalled();
        expect(screen.getByRole('alert')).toHaveTextContent('ne correspondent pas');
    });

    it('envoie le mot de passe quand les deux champs sont valides', () => {
        const onSubmit = vi.fn();

        render(<PasswordDialog open userName="Agent test" onSubmit={onSubmit} onCancel={() => {}} />);
        fill('motdepasse123', 'motdepasse123');

        expect(onSubmit).toHaveBeenCalledWith('motdepasse123');
    });
});
