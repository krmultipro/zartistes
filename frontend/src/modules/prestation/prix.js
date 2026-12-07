export const euros = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' })

export function afficherPrixBase(prix) {
  return prix == null ? 'Sur devis' : `À partir de ${euros.format(prix)}`
}
