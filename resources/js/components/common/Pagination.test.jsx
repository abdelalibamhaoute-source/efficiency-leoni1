import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Pagination from './Pagination';

describe('Pagination', () => {
    it('ne s’affiche pas quand il n’y a qu’une page', () => {
        const { container } = render(<Pagination currentPage={1} lastPage={1} onPageChange={() => {}} />);

        expect(container).toBeEmptyDOMElement();
    });

    it('signale la page courante et passe à la page suivante', () => {
        const onPageChange = vi.fn();

        render(<Pagination currentPage={2} lastPage={5} onPageChange={onPageChange} />);

        expect(screen.getByRole('button', { name: '2' })).toHaveAttribute('aria-current', 'page');

        fireEvent.click(screen.getByRole('button', { name: 'Suivant' }));

        expect(onPageChange).toHaveBeenCalledWith(3);
    });
});
