# 0013 — Gestionnaire de fichiers et dossiers lisibles des plugins

Date : 2026-12-14 · Statut : accepté

## Contexte

Les images de Célébrités et de Médias étaient rangées à plat (`images/<uuid>.jpg`) dans le stockage de chaque plugin :
impossible de retrouver les fichiers d'une fiche sur le disque ou de les parcourir dans l'application. Le composant
`ui-file-manager` d'ic-angular-uikit permet d'offrir un explorateur, à condition que le serveur expose un listing
commun et reste seul juge des droits.

## Décision

- **Contrat du cœur** (0.1.9) : `App\Plugin\Sdk\Files\FileProvider` (balise `icc.file_provider`, appliquée
  automatiquement à tout service qui l'implémente), avec `FileEntry`, `FileListing`, `FileException` (message déjà
  traduit + statut HTTP) et `FileNames` (noms lisibles sûrs, suffixe « (2) », chemins relatifs validés).
  Un fournisseur liste un dossier, accepte ou refuse l'envoi et la suppression ; il vérifie lui-même les droits.
- **Plugin `imperium.files`** : agrège les fournisseurs (identifiants globaux `{clé}:{identifiant local}`, aucun
  chemin ne transite) et ajoute un **espace partagé** libre (dossiers, envoi, renommage, déplacement, suppression ;
  25 Mo par fichier). Droits dédiés `imperium.files.view` / `imperium.files.manage` ; les dossiers d'un plugin
  exigent en plus ses propres droits (`imperium.media.view`, édition des fiches…).
- **Dossiers lisibles** : un dossier par fiche, nommé d'après elle (« Inception (2010) », « Marion Cotillard »),
  renommé quand le titre ou le nom change, unique (index en base + vérification du disque). Les chemins des images
  sont enregistrés **relatifs au dossier de la fiche** : renommer la fiche ne renomme qu'un dossier.
  - Célébrités : `<Nom>/Galerie/{Envoyées,Téléchargements,Immich,TMDB,Wikimedia}/`, vignettes dans `<Nom>/.vignettes/`.
  - Médias : `{Films,Séries TV}/<Titre (année)>/` avec `Affiche`, `Fond`, `Affiches/`, `Fonds/`, `Logos/`, `.vignettes/`.
- **Dans les dossiers des plugins**, seuls l'envoi (dans « Envoyées » d'une galerie : l'image rejoint la galerie)
  et la suppression (retrait de la galerie / des médias de la fiche) sont permis ; ni renommage ni déplacement libre,
  pour que la base et le disque restent cohérents.
- **Migration des fichiers existants** : en tâche de fond (`plugin_jobs`), par lots, déclenchée par la consultation
  des listes (verrou, aucun hook d'installation n'existant hors migrations). Les anciennes valeurs (sans `/`) restent
  lues dans `images/` jusqu'à la fin ; un marqueur `.disposition-2` signale la fin.

## Conséquences

- Célébrités 2.2 et Médias 1.2 exigent le cœur ^0.1.9.
- Les fichiers de l'espace partagé sont servis avec `nosniff`, une CSP `sandbox` et en pièce jointe sauf types
  d'aperçu sûrs (images raster, vidéo, audio, PDF, texte) ; les liens symboliques et noms cachés sont refusés.
- Un autre plugin peut publier ses fichiers en implémentant `FileProvider`, sans dépendre de `imperium.files`.
