// Petites fonctions d'affichage partagées.

/** Date de l'API (UTC, ex. 2026-12-03T05:31:22+00:00) affichée à l'heure du navigateur. */
export function formaterDate(iso, { avecHeure = true } = {}) {
  if (!iso) {
    return ''
  }
  return new Date(iso).toLocaleString('fr-FR', avecHeure ? { dateStyle: 'long', timeStyle: 'short' } : { dateStyle: 'long' })
}

/**
 * Sécurité : un lien saisi par un utilisateur n'est rendu cliquable que s'il est en https://.
 * Un lien « javascript:… » exécuterait du code au clic (XSS). L'API refuse déjà ces liens :
 * ce contrôle est une seconde barrière, côté affichage.
 */
export function lienHttps(valeur) {
  try {
    const url = new URL(valeur)
    return url.protocol === 'https:' ? url.href : null
  } catch {
    return null
  }
}

/** Nom à afficher : le pseudo s'il existe (l'API omet les champs vides), sinon l'identifiant. */
export function nomAffiche(utilisateur) {
  return utilisateur?.pseudo || utilisateur?.identifiant || 'Utilisateur'
}
