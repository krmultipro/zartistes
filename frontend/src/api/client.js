// Appels HTTP vers l'API Symfony, partagés par les quatre modules.
// Le proxy Vite transmet /api/... à Symfony (voir vite.config.js) : pas d'URL absolue ici.

/** Erreur renvoyée par l'API, avec son code HTTP et les erreurs de chaque champ (422). */
export class ErreurApi extends Error {
  constructor(statut, message, violations = {}) {
    super(message)
    this.statut = statut
    // { email: 'Cet email est déjà utilisé.', '': 'erreur générale du formulaire' }
    this.violations = violations
  }
}

/**
 * Appelle l'API et renvoie le JSON de la réponse (ou null pour une réponse vide, ex. 204).
 * - corps : objet envoyé en JSON ;
 * - jeton : ajouté dans l'en-tête Authorization (jamais dans l'URL : elle finit dans les journaux) ;
 * - methode : GET par défaut.
 * Lance une ErreurApi si le code HTTP n'est pas 2xx.
 */
export async function appelerApi(chemin, { methode = 'GET', corps, jeton } = {}) {
  const entetes = {
    // Sans cet en-tête, API Platform répond en JSON-LD (@context, @id…).
    Accept: 'application/json',
  }
  if (corps !== undefined) {
    // PATCH : API Platform attend le format « merge-patch » (seuls les champs envoyés changent).
    entetes['Content-Type'] = methode === 'PATCH' ? 'application/merge-patch+json' : 'application/json'
  }
  if (jeton) {
    entetes.Authorization = `Bearer ${jeton}`
  }

  let reponse
  try {
    reponse = await fetch(`/api${chemin}`, {
      method: methode,
      headers: entetes,
      body: corps === undefined ? undefined : JSON.stringify(corps),
    })
  } catch {
    throw new ErreurApi(0, 'Le serveur ne répond pas. Vérifiez votre connexion puis réessayez.')
  }

  const texte = await reponse.text()
  let donnees = null
  if (texte !== '') {
    try {
      donnees = JSON.parse(texte)
    } catch {
      donnees = null
    }
  }

  if (!reponse.ok) {
    throw new ErreurApi(reponse.status, lireMessage(reponse.status, donnees), lireViolations(donnees))
  }

  return donnees
}

// Message lisible : « detail » (API Platform), « message » (connexion), sinon un texte par défaut.
function lireMessage(statut, donnees) {
  if (donnees?.violations?.length) {
    return 'Certains champs sont à corriger.'
  }
  if (typeof donnees?.detail === 'string' && donnees.detail !== '') {
    return donnees.detail
  }
  if (typeof donnees?.message === 'string' && donnees.message !== '') {
    return donnees.message
  }
  const parDefaut = {
    401: 'Vous devez vous connecter.',
    403: 'Vous n’avez pas le droit de faire cette action.',
    404: 'Élément introuvable.',
    429: 'Trop de tentatives. Patientez avant de réessayer.',
  }
  return parDefaut[statut] ?? 'Une erreur est survenue. Réessayez plus tard.'
}

// Erreurs de validation (422) : { champ: message }. Un propertyPath vide concerne tout le formulaire.
function lireViolations(donnees) {
  const violations = {}
  for (const violation of donnees?.violations ?? []) {
    violations[violation.propertyPath] ??= violation.message
  }
  return violations
}
