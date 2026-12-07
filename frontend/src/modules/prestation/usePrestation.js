import { useEffect, useState } from 'react'
import { lirePrestation } from './prestationApi.js'

export function usePrestation(id) {
  const [prestation, setPrestation] = useState(null)
  const [erreur, setErreur] = useState('')

  useEffect(() => {
    let actif = true
    lirePrestation(id)
      .then(fiche => { if (actif) setPrestation(fiche) })
      .catch(e => {
        if (actif) setErreur(e.statut === 404 ? 'Cette prestation est indisponible.' : e.message)
      })
    return () => { actif = false }
  }, [id])

  return { prestation, erreur }
}
