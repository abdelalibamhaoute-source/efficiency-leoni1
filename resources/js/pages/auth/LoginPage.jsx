import BrandMark from '../../components/common/BrandMark';
import { APP_NAME } from '../../utils/labels';
import React, { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { motion } from 'framer-motion';
import { useAuth } from '../../contexts/AuthContext';

export default function LoginPage() {
    const navigate = useNavigate();
    const { login, isAuthenticated } = useAuth();

    const [form, setForm] = useState({ email: '', password: '' });
    const [error, setError] = useState('');
    const [submitting, setSubmitting] = useState(false);

    if (isAuthenticated) {
        return <Navigate to="/" replace />;
    }

    const handleChange = (event) => {
        const { name, value } = event.target;

        setForm((prev) => ({ ...prev, [name]: value }));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        setError('');
        setSubmitting(true);

        try {
            await login(form);
            navigate('/');
        } catch (err) {
            const validationErrors = err?.response?.data?.errors;
            const firstValidationError = validationErrors ? Object.values(validationErrors)[0] : null;

            if (Array.isArray(firstValidationError)) {
                setError(firstValidationError[0]);
            } else {
                setError(err?.response?.data?.message || 'Connexion impossible. Vérifiez votre réseau et réessayez.');
            }
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <main className="login-page d-flex align-items-center justify-content-center px-3 py-5">
            <motion.section
                initial={{ opacity: 0, y: 16 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.35, ease: 'easeOut' }}
                className="card border-0 shadow-lg w-100"
                style={{ maxWidth: '420px' }}
                aria-labelledby="login-title"
            >
                <div className="card-body p-4 p-md-5">
                    <header className="text-center mb-4">
                        <BrandMark variant="dark" className="login-brand-logo" />
                        <h1 id="login-title" className="h4 fw-bold mt-2 mb-1">{APP_NAME}</h1>
                        <p className="text-muted mb-0">Connectez-vous pour continuer</p>
                    </header>

                    {error && (
                        <div className="alert alert-danger" role="alert">
                            {error}
                        </div>
                    )}

                    <form onSubmit={handleSubmit}>
                        <div className="mb-3">
                            <label htmlFor="login-email" className="form-label">Adresse e-mail</label>
                            <input
                                id="login-email"
                                type="email"
                                name="email"
                                className="form-control"
                                value={form.email}
                                onChange={handleChange}
                                autoComplete="username"
                                required
                            />
                        </div>

                        <div className="mb-4">
                            <label htmlFor="login-password" className="form-label">Mot de passe</label>
                            <input
                                id="login-password"
                                type="password"
                                name="password"
                                className="form-control"
                                value={form.password}
                                onChange={handleChange}
                                autoComplete="current-password"
                                minLength={6}
                                required
                            />
                        </div>

                        <button type="submit" className="btn btn-primary w-100 py-2" disabled={submitting}>
                            {submitting ? 'Connexion en cours…' : 'Se connecter'}
                        </button>
                    </form>
                </div>
            </motion.section>
        </main>
    );
}
