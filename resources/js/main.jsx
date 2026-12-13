import React from 'react';
import ReactDOM from 'react-dom/client';
import 'bootstrap/dist/css/bootstrap.min.css';
// Importée APRÈS Bootstrap : ses variables et surcharges doivent l'emporter.
import '../css/app.css';
import App from './App.jsx';

ReactDOM.createRoot(document.getElementById('app')).render(
    <React.StrictMode>
        <App />
    </React.StrictMode>
);
