const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' });
const dateTimeFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });
const moneyFormat = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });

const EMPTY = '—';
const numberFormat = new Intl.NumberFormat('fr-FR');
const sizeFormat = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });

export const formatDate = (value) => (value ? dateFormat.format(new Date(value)) : EMPTY);

export const formatDateTime = (value) => (value ? dateTimeFormat.format(new Date(value)) : EMPTY);

/** Les montants arrivent de l'API sous forme de chaînes (« 2500.50 »). */
export const formatMoney = (value) =>
  value === null || value === undefined || value === '' ? EMPTY : moneyFormat.format(Number(value));

const pad = (number) => String(number).padStart(2, '0');

/** ISO 8601 de l'API → valeur d'un champ <input type="datetime-local"> (heure locale). */
export function toInputDateTime(value) {
  if (!value) return '';

  const date = new Date(value);

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** Valeur d'un champ datetime-local (heure locale) → ISO 8601 en UTC, sans ambiguïté de fuseau. */
export const fromInputDateTime = (value) => (value ? new Date(value).toISOString() : null);

export const formatKilometers = (value) =>
  value === null || value === undefined ? EMPTY : `${numberFormat.format(Number(value))} km`;

export function formatFileSize(bytes) {
  if (bytes < 1024) return `${bytes} o`;
  if (bytes < 1024 * 1024) return `${sizeFormat.format(bytes / 1024)} Ko`;

  return `${sizeFormat.format(bytes / (1024 * 1024))} Mo`;
}