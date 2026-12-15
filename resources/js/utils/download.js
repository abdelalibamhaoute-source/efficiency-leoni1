import api from '../api/axios';

/**
 * Télécharge un fichier généré par l’API. Le jeton d’authentification est envoyé
 * par le client API, donc on passe par un blob plutôt que par un simple lien.
 */
export async function downloadFile(url, params, filename) {
    const response = await api.get(url, { params, responseType: 'blob' });
    const objectUrl = URL.createObjectURL(response.data);

    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();

    setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
}
