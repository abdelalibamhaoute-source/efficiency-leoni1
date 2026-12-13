import axios from 'axios';

const api = axios.create({
    baseURL: '/api',
    headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    },
});

api.interceptors.request.use((config) => {
    const token = localStorage.getItem('token');

    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }

    return config;
});

// Session expirée ou révoquée : on purge le jeton et on renvoie vers la connexion.
// Un 401 issu de la connexion elle-même (mauvais identifiants) est géré par la page.
api.interceptors.response.use(
    (response) => response,
    (error) => {
        const isLoginCall = error.config?.url?.endsWith('/login');

        if (error.response?.status === 401 && !isLoginCall) {
            localStorage.removeItem('token');

            if (window.location.pathname !== '/login') {
                window.location.assign('/login');
            }
        }

        return Promise.reject(error);
    }
);

export default api;
