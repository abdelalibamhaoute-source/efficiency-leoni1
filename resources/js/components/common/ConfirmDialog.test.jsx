import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import ConfirmDialog from './ConfirmDialog';

describe('ConfirmDialog', () => {
    it('ne s’affiche pas quand elle est fermée', () => {
        render(<ConfirmDialog open={false} onConfirm={() => {}} onCancel={() => {}} />);

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('appelle onConfirm quand on confirme', () => {
        const onConfirm = vi.fn();

        render(<ConfirmDialog open message="Supprimer cette équipe ?" onConfirm={onConfirm} onCancel={() => {}} />);

        expect(screen.getByRole('dialog')).toHaveTextContent('Supprimer cette équipe ?');
        fireEvent.click(screen.getByRole('button', { name: 'Confirmer' }));

        expect(onConfirm).toHaveBeenCalledTimes(1);
    });

    it('appelle onCancel quand on annule', () => {
        const onCancel = vi.fn();

        render(<ConfirmDialog open onConfirm={() => {}} onCancel={onCancel} />);
        fireEvent.click(screen.getByRole('button', { name: 'Annuler' }));

        expect(onCancel).toHaveBeenCalledTimes(1);
    });
});
