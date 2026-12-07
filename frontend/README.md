# Frontend React de Zartist

Depuis la racine du dépôt, lancer `bash scripts/demarrer.sh` dans Git Bash (Windows) ou dans un terminal Linux/macOS, puis ouvrir [React](http://localhost:5173).

Les appels du frontend utilisent `/api/…`. Le proxy Vite transmet la requête à Symfony, y compris l’en-tête d’authentification. Les sources de `src/` sont montées dans le conteneur pour le rechargement pendant le développement.

- [Premier démarrage et gestion de Docker](../README.md)
- [Modules et fichiers partagés par le binôme](ARCHITECTURE.md)
