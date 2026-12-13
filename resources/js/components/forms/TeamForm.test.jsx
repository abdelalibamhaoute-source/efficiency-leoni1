import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import TeamForm from './TeamForm';

describe('TeamForm', () => {
    it('associe le champ à son libellé et envoie le nom saisi', () => {
        const onSubmit = vi.fn();

        render(<TeamForm onSubmit={onSubmit} submitting={false} />);
        fireEvent.change(screen.getByLabelText('Nom de l’équipe'), { target: { value: 'ligne 09' } });
        fireEvent.click(screen.getByRole('button', { name: 'Enregistrer' }));

        expect(onSubmit).toHaveBeenCalledWith({ name: 'ligne 09', is_active: true });
    });
});
