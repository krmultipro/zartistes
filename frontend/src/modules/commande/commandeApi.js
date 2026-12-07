export function listerMesCommandes(appeler, page, artiste = false) {
  const vue = artiste ? '&vue=recues_en_cours' : ''
  return appeler(`/commandes?page=${page}${vue}`, { accept: 'application/ld+json' })
}

export function creerCommande(appeler, prestation, saisie, sansCompte = false) {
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

  const corps = {
    prestationId: prestation.id,
    descriptionDemande: saisie.get('descriptionDemande').trim(),
    reponsesForm,
  }
  if (sansCompte) {
    corps.emailClientExterne = saisie.get('emailClientExterne').trim()
    corps.nomClientExterne = saisie.get('nomClientExterne').trim() || null
  }

  return appeler(sansCompte ? '/commandes/externes' : '/commandes', {
    methode: 'POST',
    corps,
  })
}
