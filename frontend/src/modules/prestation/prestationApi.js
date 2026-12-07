import { appelerApi } from '../../api/client.js'

export function listerPrestations(page) {
  // Le format JSON-LD indique si une page suivante existe.
  return appelerApi(`/prestations?page=${page}`, { accept: 'application/ld+json' })
}

export function lirePrestation(id) {
  return appelerApi(`/prestations/${encodeURIComponent(id)}`)
}
