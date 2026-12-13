import React, { useCallback, useEffect, useState } from 'react';
import { FaEdit, FaKey, FaSearch, FaTimes, FaToggleOff, FaToggleOn, FaUserPlus, FaUserShield } from 'react-icons/fa';
import api from '../../api/axios';
import AlertMessage from '../../components/common/AlertMessage';
import ConfirmButton from '../../components/common/ConfirmButton';
import EmptyState from '../../components/common/EmptyState';
import LoaderOverlay from '../../components/common/LoaderOverlay';
import PageHeader from '../../components/common/PageHeader';
import Pagination from '../../components/common/Pagination';
import PasswordDialog from '../../components/common/PasswordDialog';
import UserForm from '../../components/forms/UserForm';
import { roleLabel } from '../../utils/labels';

const ROLE_BADGE_CLASSES = {
    admin: 'bg-dark',
    shift_leader: 'bg-primary',
};

function firstValidationError(err) {
    const errors = err?.response?.data?.errors;
    const first = errors ? Object.values(errors)[0] : null;

    return Array.isArray(first) ? first[0] : null;
}

export default function UsersConfigurationPage() {
    const [users, setUsers] = useState([]);
    const [teams, setTeams] = useState([]);
    const [search, setSearch] = useState('');
    const [pagination, setPagination] = useState({ current_page: 1, last_page: 1 });
    const [editingUser, setEditingUser] = useState(null);
    const [formKey, setFormKey] = useState(0);
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [passwordTarget, setPasswordTarget] = useState(null);
    const [passwordSubmitting, setPasswordSubmitting] = useState(false);
    const [passwordError, setPasswordError] = useState('');

    // Pagination réelle : l'API renvoie 10 comptes par page, la page doit permettre de tous les atteindre.
    const loadUsers = useCallback(async ({ page = 1, term = '' } = {}) => {
        setLoading(true);
        setError('');

        try {
            const [usersResponse, teamsResponse] = await Promise.all([
                api.get('/users', { params: { page, search: term } }),
                api.get('/teams', { params: { per_page: 200 } }),
            ]);

            setUsers(usersResponse.data.data || []);
            setPagination({
                current_page: usersResponse.data.current_page,
                last_page: usersResponse.data.last_page,
            });
            setTeams(teamsResponse.data.data || []);
        } catch (err) {
            setError('Erreur lors du chargement des utilisateurs.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadUsers();
    }, [loadUsers]);

    const reload = () => loadUsers({ page: pagination.current_page, term: search });

    const handleSearch = (event) => {
        event.preventDefault();
        loadUsers({ page: 1, term: search });
    };

    const handleCreateOrUpdate = async (payload) => {
        setSubmitting(true);
        setMessage('');
        setError('');

        try {
            if (editingUser) {
                await api.patch(`/users/${editingUser.id}`, payload);
                setMessage('Utilisateur mis à jour avec succès.');
            } else {
                await api.post('/users', payload);
                setMessage('Utilisateur créé avec succès.');
            }

            setEditingUser(null);
            setFormKey((key) => key + 1);
            reload();
        } catch (err) {
            setError(err?.response?.data?.message || firstValidationError(err) || 'Erreur lors de l’enregistrement.');
        } finally {
            setSubmitting(false);
        }
    };

    const handleStatusToggle = async (user) => {
        setMessage('');
        setError('');

        try {
            await api.patch(`/users/${user.id}/status`, { is_active: !user.is_active });
            setMessage('Statut utilisateur mis à jour.');
            reload();
        } catch (err) {
            setError(err?.response?.data?.message || 'Erreur lors du changement de statut.');
        }
    };

    const openPasswordDialog = (user) => {
        setMessage('');
        setPasswordError('');
        setPasswordTarget(user);
    };

    const closePasswordDialog = useCallback(() => setPasswordTarget(null), []);

    const handlePasswordSubmit = async (password) => {
        setPasswordSubmitting(true);
        setPasswordError('');

        try {
            await api.patch(`/users/${passwordTarget.id}/password`, {
                password,
                password_confirmation: password,
            });
            setPasswordTarget(null);
            setMessage('Mot de passe mis à jour avec succès.');
        } catch (err) {
            setPasswordError(err?.response?.data?.message || firstValidationError(err) || 'Erreur lors du changement du mot de passe.');
        } finally {
            setPasswordSubmitting(false);
        }
    };

    return (
        <div>
            <PageHeader
                title="Configuration utilisateurs"
                subtitle="Créer, modifier, activer ou désactiver les comptes."
            />

            <AlertMessage type="success" message={message} />
            <AlertMessage type="danger" message={error} />

            <div className="row g-4">
                <div className="col-lg-4">
                    <div className="card h-100">
                        <div className="card-body">
                            <h2 className="h5 mb-3 d-flex align-items-center gap-2">
                                {editingUser ? (
                                    <FaUserShield className="text-primary" aria-hidden="true" />
                                ) : (
                                    <FaUserPlus className="text-primary" aria-hidden="true" />
                                )}
                                <span>{editingUser ? 'Modifier utilisateur' : 'Nouvel utilisateur'}</span>
                            </h2>

                            <UserForm
                                key={`${formKey}-${editingUser?.id ?? 'new'}`}
                                initialData={editingUser}
                                onSubmit={handleCreateOrUpdate}
                                submitting={submitting}
                                teams={teams}
                                isEdit={!!editingUser}
                            />

                            {editingUser && (
                                <button
                                    type="button"
                                    className="btn btn-secondary mt-3 d-inline-flex align-items-center gap-2"
                                    onClick={() => setEditingUser(null)}
                                >
                                    <FaTimes aria-hidden="true" />
                                    <span>Annuler</span>
                                </button>
                            )}
                        </div>
                    </div>
                </div>

                <div className="col-lg-8">
                    <div className="card">
                        <div className="card-body">
                            <form className="row g-2 mb-3" onSubmit={handleSearch} role="search">
                                <div className="col-md-9">
                                    <label htmlFor="users-search" className="visually-hidden">Rechercher un utilisateur</label>
                                    <input
                                        id="users-search"
                                        type="search"
                                        className="form-control"
                                        placeholder="Rechercher un utilisateur..."
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                    />
                                </div>
                                <div className="col-md-3">
                                    <button type="submit" className="btn btn-dark w-100 d-flex align-items-center justify-content-center gap-2">
                                        <FaSearch aria-hidden="true" />
                                        <span>Rechercher</span>
                                    </button>
                                </div>
                            </form>

                            {loading ? (
                                <LoaderOverlay text="Chargement des utilisateurs..." />
                            ) : (
                                <div className="table-responsive">
                                    <table className="table table-hover align-middle">
                                        <caption className="visually-hidden">Liste des utilisateurs</caption>
                                        <thead>
                                            <tr>
                                                <th scope="col">Nom</th>
                                                <th scope="col">E-mail</th>
                                                <th scope="col">Rôle</th>
                                                <th scope="col">Équipe</th>
                                                <th scope="col">Statut</th>
                                                <th scope="col">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {users.length > 0 ? (
                                                users.map((user) => (
                                                    <tr key={user.id}>
                                                        <td className="fw-semibold">{user.name}</td>
                                                        <td>{user.email}</td>
                                                        <td>
                                                            <span className={`badge ${ROLE_BADGE_CLASSES[user.role] || 'bg-secondary'}`}>
                                                                {roleLabel(user.role)}
                                                            </span>
                                                        </td>
                                                        <td>{user.team?.name || '-'}</td>
                                                        <td>
                                                            <span className={`badge ${user.is_active ? 'bg-success' : 'bg-secondary'}`}>
                                                                {user.is_active ? 'Actif' : 'Inactif'}
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <div className="d-flex flex-wrap gap-2">
                                                                <button
                                                                    type="button"
                                                                    className="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2"
                                                                    onClick={() => setEditingUser(user)}
                                                                >
                                                                    <FaEdit aria-hidden="true" />
                                                                    <span>Modifier</span>
                                                                </button>

                                                                <button
                                                                    type="button"
                                                                    className="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-2"
                                                                    onClick={() => openPasswordDialog(user)}
                                                                >
                                                                    <FaKey aria-hidden="true" />
                                                                    <span>Mot de passe</span>
                                                                </button>

                                                                <ConfirmButton
                                                                    className="btn btn-outline-danger btn-sm d-inline-flex align-items-center gap-2"
                                                                    confirmMessage={`${user.is_active ? 'Désactiver' : 'Activer'} le compte de ${user.name} ?`}
                                                                    onConfirm={() => handleStatusToggle(user)}
                                                                >
                                                                    {user.is_active ? <FaToggleOff aria-hidden="true" /> : <FaToggleOn aria-hidden="true" />}
                                                                    <span>{user.is_active ? 'Désactiver' : 'Activer'}</span>
                                                                </ConfirmButton>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))
                                            ) : (
                                                <tr>
                                                    <td colSpan="6">
                                                        <EmptyState
                                                            title="Aucun utilisateur trouvé"
                                                            description="Essayez un autre mot-clé ou créez un nouvel utilisateur."
                                                        />
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            )}

                            <Pagination
                                currentPage={pagination.current_page}
                                lastPage={pagination.last_page}
                                onPageChange={(page) => loadUsers({ page, term: search })}
                            />
                        </div>
                    </div>
                </div>
            </div>

            <PasswordDialog
                open={passwordTarget !== null}
                userName={passwordTarget?.name || ''}
                submitting={passwordSubmitting}
                error={passwordError}
                onSubmit={handlePasswordSubmit}
                onCancel={closePasswordDialog}
            />
        </div>
    );
}
