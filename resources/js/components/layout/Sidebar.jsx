import BrandMark from '../common/BrandMark';
import { APP_NAME } from '../../utils/labels';
import React, { useEffect } from 'react';
import {
    FaChartLine,
    FaCogs,
    FaLayerGroup,
    FaListAlt,
    FaTachometerAlt,
    FaTimes,
    FaUsers,
    FaCalculator,
} from 'react-icons/fa';
import { NavLink } from 'react-router-dom';
import { useAuth } from '../../contexts/AuthContext';

const commonLinks = [
    { to: '/', label: 'Tableau de bord', icon: <FaTachometerAlt /> },
    { to: '/calculations', label: 'Calculer l’efficience', icon: <FaCalculator /> },
    { to: '/history', label: 'Historique', icon: <FaListAlt /> },
    { to: '/statistics', label: 'Statistiques', icon: <FaChartLine /> },
];

const adminLinks = [
    { to: '/teams', label: 'Gestion des équipes', icon: <FaUsers /> },
    { to: '/references', label: 'Gestion des références', icon: <FaLayerGroup /> },
    { to: '/configuration/users', label: 'Configuration', icon: <FaCogs /> },
];

export default function Sidebar({ isOpen = false, onClose }) {
    const { isAdmin } = useAuth();
    const links = isAdmin ? [...commonLinks, ...adminLinks] : commonLinks;

    // Sur mobile, la touche Échap ferme le menu.
    useEffect(() => {
        if (!isOpen) {
            return undefined;
        }

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        document.addEventListener('keydown', handleKeyDown);

        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, onClose]);

    return (
        <>
            {isOpen && <div className="app-overlay d-lg-none" onClick={onClose} aria-hidden="true" />}

            <aside
                id="app-sidebar"
                className={`app-sidebar ${isOpen ? 'is-open' : ''}`}
                aria-label="Navigation principale"
            >
                <div className="d-flex justify-content-between align-items-start mb-4">
                    <div>
                        <BrandMark variant="light" className="app-brand-logo" />
                        <div className="small opacity-75">{APP_NAME}</div>
                    </div>

                    <button
                        type="button"
                        className="btn btn-sm btn-outline-light d-lg-none"
                        onClick={onClose}
                        aria-label="Fermer le menu"
                    >
                        <FaTimes aria-hidden="true" />
                    </button>
                </div>

                <nav>
                    <ul className="list-unstyled d-flex flex-column gap-1 mb-0">
                        {links.map((link) => (
                            <li key={link.to}>
                                <NavLink
                                    to={link.to}
                                    end={link.to === '/'}
                                    onClick={onClose}
                                    className="app-nav-link"
                                >
                                    <span aria-hidden="true">{link.icon}</span>
                                    <span>{link.label}</span>
                                </NavLink>
                            </li>
                        ))}
                    </ul>
                </nav>
            </aside>
        </>
    );
}
