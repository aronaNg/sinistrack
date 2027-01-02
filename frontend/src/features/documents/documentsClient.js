import { apiClient } from '../../api/client';

/** Dépôt d'un fichier (multipart). Hors du store : un `File` n'est pas sérialisable. */
export async function uploadDocument({ claimId, file, category, onProgress }) {
  const form = new FormData();
  form.append('file', file);
  form.append('category', category);

  const response = await apiClient({
    url: `/claims/${claimId}/documents`,
    method: 'POST',
    data: form,
    onUploadProgress: (event) => {
      if (event.total) onProgress?.(Math.round((event.loaded / event.total) * 100));
    },
  });

  return response.data.data;
}

/** Récupère le fichier avec la session de l'utilisateur (cookies, CSRF, session expirée gérée par les intercepteurs). */
export async function fetchDocumentBlob(item) {
  const response = await apiClient({ url: `/documents/${item.id}/download`, method: 'GET', responseType: 'blob' });

  return response.data;
}

/** Télécharge un document sous son nom d'origine. */
export async function downloadDocument(item) {
  const blob = await fetchDocumentBlob(item);
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');

  link.href = url;
  link.download = item.original_name;
  document.body.append(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}