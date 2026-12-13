/**
 * Libellés affichés à l'utilisateur. Les valeurs techniques (admin, shift_leader) restent
 * celles de l'API ; seules les étiquettes changent ici.
 */
export const APP_NAME = 'Efficiency LEONI';

const ROLE_LABELS = {
    admin: 'Administrateur',
    shift_leader: 'Shift leader',
};

export function roleLabel(role) {
    return ROLE_LABELS[role] || role || '-';
}
