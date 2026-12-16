import React from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '../../contexts/AuthContext';
import Loader from './Loader';

function formatHour(value) {
    if (!value) {
        return '';
    }

    return new Intl.DateTimeFormat('fr-MA', { hour: '2-digit', minute: '2-digit' }).format(new Date(value));
}

export default function ProtectedRoute({ children }) {
    const { isAuthenticated, loading, user } = useAuth();
    const location = useLocation();

    if (loading) {
        return <Loader />;
    }

    if (!isAuthenticated) {
        return <Navigate to="/login" replace />;
    }

    // Mot de passe temporaire : seule la page du profil (changement du mot de passe) reste accessible.
    if (user?.must_change_password) {
        if (location.pathname !== '/profile') {
            return <Navigate to="/profile" replace />;
        }

        return (
            <>
                <div className="alert alert-warning m-3" role="alert">
                    Votre mot de passe est temporaire. Changez-le avant {formatHour(user.password_expires_at)} pour garder votre accès.
                </div>
                {children}
            </>
        );
    }

    return children;
}
