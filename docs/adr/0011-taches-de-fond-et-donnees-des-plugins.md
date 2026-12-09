# 0011 — Tâches de fond et données des plugins

Date : 2026-12-08 · Statut : accepté

## Contexte

Le plugin « Téléchargeur de médias » (`imperium.downloader`) lance yt-dlp / gallery-dl : un téléchargement dure de
quelques secondes à plusieurs dizaines de minutes et produit des fichiers à conserver. Le cœur n'offrait ni file de
tâches pour les plugins (la file `plugins` sert aux installations et ne doit pas être retardée), ni répertoire
persistant : `var/` n'est pas un volume dans l'image Docker, et les fichiers d'un plugin ne doivent pas vivre dans le
dossier de son code (remplacé à chaque mise à jour).

## Décision (cœur 0.1.4)

- **File `plugin_jobs`** (Messenger, transport Doctrine, sans nouvelle tentative : le plugin gère l'échec) consommée
  par un **worker distinct** : service `jobs` de `docker/compose.yaml`, `tools/dev-jobs-worker.sh` en développement.
  Un plugin y route ses messages depuis `prependExtension()` :
  `framework.messenger.routing: { Mon\Message::class: plugin_jobs }`. Handlers autoconfigurés (`#[AsMessageHandler]`).
- **Redémarrage des workers** : `PluginWorkerRestartSubscriber` arrête désormais *tout* worker dont le conteneur ne
  correspond plus au registre (empreinte relue toutes les 5 s, comparée au suffixe du répertoire de cache chargé).
  Le worker des tâches recharge ainsi les plugins après une installation faite par l'autre worker.
- **Données persistantes** : service `App\Plugin\Storage\PluginStorage` — `directory($pluginId)` renvoie
  `{ICC_PLUGIN_DATA_DIR}/{id}` (créé en 0750 ; `var/plugin-data` par défaut, `/data/plugin-data` dans l'image), hors de
  `public/`, partagé par l'API et les workers. **Effacé à la désinstallation**, comme les réglages.
- **Outils externes** : l'image ne les embarque pas par défaut. `--build-arg ICC_MEDIA_TOOLS=1` installe ffmpeg,
  yt-dlp et gallery-dl dans un venv `/opt/media-tools`. Un plugin ne choisit jamais l'exécutable par un réglage.
- Icône `download` ajoutée aux icônes de menu autorisées.

## Conséquences

- Un message en file pour un plugin désinstallé entre-temps ne peut plus être désérialisé : il part dans `failed`.
- Les tâches s'exécutent l'une après l'autre (un worker) ; lancer plusieurs `jobs` pour paralléliser.
- Les plugins qui manipulent des fichiers doivent appliquer leurs propres quotas et durées de conservation.

## Téléchargeur de médias — choix de sécurité

- Liens reconstruits à partir d'une liste blanche d'hôtes et de formes de chemin par plateforme (`MediaUrl`) : jamais
  d'URL arbitraire, jamais de playlist ni de profil entier ; yt-dlp sans extracteur générique (`all,-generic`), lien
  passé après `--`, `--ignore-config` / `--config-ignore`, processus sans shell.
- Environnement des outils vidé des variables de l'application (`ToolEnvironment`), HOME/XDG dans le dossier de travail.
- Cookies de session (réglages `secret`, chiffrés) écrits en 0600 dans le dossier de travail le temps du
  téléchargement, puis effacés ; masqués dans les détails d'erreur.
- Fichiers acceptés selon leur type MIME réel (liste blanche image/vidéo/audio), renommés en UUID, servis par le
  contrôleur après le Voter (propriétaire ou droit `manage`, 404 sinon), `nosniff` + CSP `sandbox`.
- Quotas : débit d'ajout (20 / 10 min), téléchargements actifs, par 24 h, espace par membre ; durée, taille et délai.
