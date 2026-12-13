import React from 'react';
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import ConfirmButton from './ConfirmButton';

describe('ConfirmButton', () => {
    it('donne un nom accessible au bouton quand il ne contient qu’une icône', () => {
        render(
            <ConfirmButton ariaLabel="Supprimer l’équipe ligne 01" onConfirm={() => {}}>
                <span aria-hidden="true">x</span>
            </ConfirmButton>
        );

        expect(screen.getByRole('button', { name: 'Supprimer l’équipe ligne 01' })).toBeInTheDocument();
    });
});
