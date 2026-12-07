export function listerMesCommandes(appeler, page, artiste = false) {
  const vue = artiste ? '&vue=recues_en_cours' : ''
  return appeler(`/commandes?page=${page}${vue}`, { accept: 'application/ld+json' })
}

export function creerCommande(appeler, prestation, saisie) {
  const reponsesForm = {}
  for (const champ of prestation.champsSupplementaires) {
    const nom = `reponsesForm[${champ.id}]`
    if (champ.type === 'choix_multiple') {
      const choix = saisie.getAll(nom)
      if (choix.length) reponsesForm[champ.id] = choix
    } else {
      const valeur = saisie.get(nom)?.trim()
      if (valeur) reponsesForm[champ.id] = valeur
    }
  }

  return appeler('/commandes', {
    methode: 'POST',
    corps: {
      prestationId: prestation.id,
      descriptionDemande: saisie.get('descriptionDemande').trim(),
      reponsesForm,
    },
  })
}
