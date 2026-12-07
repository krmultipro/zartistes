// Lien interne de l’application (voir navigation.js).
import { naviguer } from '../navigation.js'

/** Lien interne : même rendu qu'un <a>, mais sans recharger la page. */
export function Lien({ vers, children, ...autres }) {
  function cliquer(event) {
    // Ctrl/Cmd + clic, clic molette : laisser le navigateur ouvrir un nouvel onglet.
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return
    }
    event.preventDefault()
    naviguer(vers)
  }
  return (
    <a href={vers} onClick={cliquer} {...autres}>
      {children}
    </a>
  )
}
