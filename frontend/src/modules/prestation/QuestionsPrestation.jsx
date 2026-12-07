import { useRef } from 'react'
import { Champ } from '../../commun/Champ.jsx'
import { motifMontant } from './prix.js'
import styles from './questionsPrestation.module.css'

export function QuestionsPrestation({ questions, onChange, violations, disabled }) {
  const prochaineCle = useRef(0)

  function nouveauChoix() {
    return { cle: prochaineCle.current++, libelle: '' }
  }

  function ajouter() {
    const cle = prochaineCle.current++
    onChange([...questions, { cle, categorie: '', type: 'texte', choix: [nouveauChoix()], estObligatoire: false, prixSupplementaire: '' }])
  }

  function modifier(cle, changement) {
    onChange(questions.map(question => question.cle === cle ? { ...question, ...changement } : question))
  }

  return (
    <fieldset className={styles.questions} disabled={disabled}>
      <legend>Questions pour le client</legend>
      {questions.map(({ cle, categorie, type, choix, estObligatoire, prixSupplementaire }, index) => {
        const chemin = `champsSupplementaires[${index}]`
        return (
          <fieldset className={styles.question} key={cle}>
            <legend>Question {index + 1}</legend>
            <Champ libelle="Intitulé de la question" value={categorie} maxLength={255} required
              pattern=".*\S.*" title="Saisissez une question."
              onChange={event => modifier(cle, { categorie: event.target.value })} erreur={violations?.[`${chemin}.categorie`]} />
            <Champ element="select" libelle="Type de réponse" value={type}
              onChange={event => modifier(cle, { type: event.target.value })}>
              <option value="texte">Texte libre</option>
              <option value="choix_unique">Choix unique</option>
              <option value="choix_multiple">Choix multiple</option>
            </Champ>
            {type !== 'texte' && (
              <div className={styles.reponses}>
                {choix.map((option, rang) => (
                  <div className={styles.reponse} key={option.cle}>
                    <Champ libelle={`Réponse proposée ${rang + 1}`} value={option.libelle} required
                      pattern=".*\S.*" title="Saisissez une réponse."
                      erreur={violations?.[`${chemin}.options[${rang}].libelle`]}
                      onChange={event => modifier(cle, {
                        choix: choix.map(item => item.cle === option.cle ? { ...item, libelle: event.target.value } : item),
                      })} />
                    {choix.length > 1 && (
                      <button type="button" className="za-bouton za-bouton--secondaire" aria-label={`Retirer la réponse ${rang + 1}`}
                        onClick={() => modifier(cle, { choix: choix.filter(item => item.cle !== option.cle) })}>Retirer</button>
                    )}
                  </div>
                ))}
                <button type="button" className="za-bouton za-bouton--secondaire"
                  onClick={() => modifier(cle, { choix: [...choix, nouveauChoix()] })}>+ Ajouter une réponse</button>
              </div>
            )}
            <label className="za-choix">
              <input type="checkbox" checked={estObligatoire}
                onChange={event => modifier(cle, { estObligatoire: event.target.checked })} />
              Exiger une réponse du client
            </label>
            <Champ libelle="Supplément pour cette question (€)" inputMode="decimal" pattern={motifMontant}
              placeholder="0,00" value={prixSupplementaire}
              aide="Laissez vide pour une question gratuite. Le supplément compte une fois si le client répond."
              title="Saisissez un montant positif ou nul avec au maximum deux décimales."
              erreur={violations?.[`${chemin}.prixSupplementaire`]}
              onChange={event => modifier(cle, { prixSupplementaire: event.target.value })} />
            <button type="button" className="za-bouton za-bouton--secondaire" aria-label={`Retirer la question ${index + 1}`}
              onClick={() => onChange(questions.filter(question => question.cle !== cle))}>Retirer la question</button>
          </fieldset>
        )
      })}
      <button type="button" className="za-bouton za-bouton--secondaire" onClick={ajouter}>Ajouter un champ</button>
    </fieldset>
  )
}
