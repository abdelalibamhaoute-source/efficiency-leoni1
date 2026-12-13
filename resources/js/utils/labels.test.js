import { describe, expect, it } from 'vitest';
import { APP_NAME, roleLabel } from './labels';

describe('libellés', () => {
    it('traduit les rôles pour l’interface', () => {
        expect(roleLabel('admin')).toBe('Administrateur');
        expect(roleLabel('shift_leader')).toBe('Shift leader');
    });

    it('affiche un tiret pour un rôle absent', () => {
        expect(roleLabel(null)).toBe('-');
    });

    it('utilise un seul nom pour l’application', () => {
        expect(APP_NAME).toBe('Efficiency LEONI');
    });
});
