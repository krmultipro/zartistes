// Appels API des demandes d'accès artiste. « appeler » vient de useSession() (jeton + gestion du 401).

export const DOMAINES = ['dessin', 'graphisme', 'video', 'photo', 'musique', 'autre']

/** GET /api/moi/demandes-acces : mes demandes, la plus récente d'abord. */
export function listerMesDemandes(appeler) {
  return appeler('/moi/demandes-acces')
}

/** POST /api/demandes-acces → 201, ou 409 (déjà artiste / déjà en attente), 403 (demandes suspendues). */
export function deposerDemande(appeler, { message, portfolio, siret, justificatif }) {
  return appeler('/demandes-acces', { methode: 'POST', corps: { message, portfolio, siret, justificatif } })
}

/** Admin — GET /api/demandes-acces?statut=…&page=… (30 par page, les plus anciennes d'abord). */
export function listerDemandes(appeler, { statut, page = 1 }) {
  const parametres = new URLSearchParams({ page: String(page) })
  if (statut) {
    parametres.set('statut', statut)
  }
  return appeler(`/demandes-acces?${parametres}`)
}

/** Admin ou auteur — GET /api/demandes-acces/{id}. */
export function lireDemande(appeler, id) {
  return appeler(`/demandes-acces/${encodeURIComponent(id)}`)
}

/** Admin — POST /api/demandes-acces/{id}/traitement { decision, message, domaine? }. */
export function traiterDemande(appeler, id, { decision, message, domaine }) {
  return appeler(`/demandes-acces/${encodeURIComponent(id)}/traitement`, {
    methode: 'POST',
    corps: decision === 'ACCEPTEE' ? { decision, message, domaine } : { decision, message },
  })
}
