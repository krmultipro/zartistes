export const euros = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' })
export const motifMontant = '[0-9]{1,8}([.,][0-9]{1,2})?'

export function normaliserMontant(saisie) {
  return saisie.trim().replace(',', '.') || null
}

export function afficherPrixBase(prix) {
  return prix == null ? 'Sur devis' : `À partir de ${euros.format(prix)}`
}
