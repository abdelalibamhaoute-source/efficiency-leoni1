import React, { useCallback, useState } from 'react';
import AppNavbar from './AppNavbar';
import Sidebar from './Sidebar';

export default function AppLayout({ children }) {
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const closeSidebar = useCallback(() => setSidebarOpen(false), []);

    return (
        <div className="app-shell">
            <a href="#main-content" className="skip-link">
                Aller au contenu
            </a>

            <Sidebar isOpen={sidebarOpen} onClose={closeSidebar} />

            <div className="app-main-column">
                <AppNavbar onToggleSidebar={() => setSidebarOpen(true)} />

                <main id="main-content" className="app-main" tabIndex={-1}>
                    {children}
                </main>
            </div>
        </div>
    );
}
