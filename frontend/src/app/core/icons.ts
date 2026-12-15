import { UiSvgIconSet, fontAwesomeSvg } from 'ic-angular-uikit';
import {
  faArrowDown, faArrowUp, faArrowUpRightFromSquare, faBan, faBars, faBell, faBookOpen, faBox, faCalendar, faCheck, faCircleExclamation,
  faCircleInfo, faCircleQuestion, faClapperboard, faComment, faCopy, faCrown, faCubes, faDownload, faEnvelope, faEye, faFilm, faFlag,
  faFloppyDisk, faFolderOpen, faGamepad, faGear, faGlobe, faGripVertical, faHandFist, faHeart, faHouse, faImage, faKey, faLanguage, faLink,
  faMagnifyingGlass, faMap, faMusic, faNewspaper, faPalette, faPaperPlane, faPencil, faPlug, faPlus, faPuzzlePiece, faRightFromBracket,
  faRightLeft, faRightToBracket, faRotate, faRotateLeft, faScroll, faShareNodes, faShieldHalved, faSliders, faStar, faStore,
  faTableColumns, faToggleOff, faToggleOn, faTrashCan, faTrophy, faUpload, faUser, faUserPlus, faUsers, faVideo, faXmark,
} from '@fortawesome/free-solid-svg-icons';

/**
 * Icônes Font Awesome (SVG, Free Solid) de l'application, importées une à une. Préfixe : `fa:` (jeu par défaut).
 * Celles proposées pour les menus doivent correspondre à App\Menu\CorePages::ICONS côté Symfony.
 * Les plugins peuvent utiliser ces icônes ; pour les autres, ils déclarent leur propre jeu (préfixe à eux).
 */
export const APP_ICONS = fontAwesomeSvg([
  faArrowDown, faArrowUp, faArrowUpRightFromSquare, faBan, faBars, faBell, faBookOpen, faBox, faCalendar, faCheck, faCircleExclamation,
  faCircleInfo, faCircleQuestion, faClapperboard, faComment, faCopy, faCrown, faCubes, faDownload, faEnvelope, faEye, faFilm, faFlag,
  faFloppyDisk, faFolderOpen, faGamepad, faGear, faGlobe, faGripVertical, faHandFist, faHeart, faHouse, faImage, faKey, faLanguage, faLink,
  faMagnifyingGlass, faMap, faMusic, faNewspaper, faPalette, faPaperPlane, faPencil, faPlug, faPlus, faPuzzlePiece, faRightFromBracket,
  faRightLeft, faRightToBracket, faRotate, faRotateLeft, faScroll, faShareNodes, faShieldHalved, faSliders, faStar, faStore,
  faTableColumns, faToggleOff, faToggleOn, faTrashCan, faTrophy, faUpload, faUser, faUserPlus, faUsers, faVideo, faXmark,
], 'fa');

/** Anciens noms Lucide (cœur ≤ 0.1.9) → nom Font Awesome. Garder en phase avec CorePages::LEGACY_ICONS. */
export const LUCIDE_TO_FA: Readonly<Record<string, string>> = {
  'arrow-down': 'arrow-down',
  'arrow-right-left': 'right-left',
  'arrow-up': 'arrow-up',
  'ban': 'ban',
  'bell': 'bell',
  'blocks': 'cubes',
  'book-open': 'book-open',
  'calendar': 'calendar',
  'check': 'check',
  'circle-alert': 'circle-exclamation',
  'circle-help': 'circle-question',
  'clapperboard': 'clapperboard',
  'copy': 'copy',
  'crown': 'crown',
  'download': 'download',
  'external-link': 'arrow-up-right-from-square',
  'eye': 'eye',
  'film': 'film',
  'flag': 'flag',
  'folder-open': 'folder-open',
  'gamepad-2': 'gamepad',
  'globe': 'globe',
  'grip-vertical': 'grip-vertical',
  'heart': 'heart',
  'house': 'house',
  'image': 'image',
  'info': 'circle-info',
  'key-round': 'key',
  'languages': 'language',
  'link': 'link',
  'log-in': 'right-to-bracket',
  'log-out': 'right-from-bracket',
  'mail': 'envelope',
  'map': 'map',
  'menu': 'bars',
  'message-circle': 'comment',
  'music': 'music',
  'newspaper': 'newspaper',
  'package': 'box',
  'palette': 'palette',
  'panels-top-left': 'table-columns',
  'pencil': 'pencil',
  'plug': 'plug',
  'plus': 'plus',
  'power': 'toggle-on',
  'power-off': 'toggle-off',
  'puzzle': 'puzzle-piece',
  'refresh-cw': 'rotate',
  'rotate-ccw': 'rotate-left',
  'save': 'floppy-disk',
  'scroll-text': 'scroll',
  'search': 'magnifying-glass',
  'send': 'paper-plane',
  'settings': 'gear',
  'share-2': 'share-nodes',
  'shield-check': 'shield-halved',
  'sliders-horizontal': 'sliders',
  'star': 'star',
  'store': 'store',
  'swords': 'hand-fist',
  'trash-2': 'trash-can',
  'trophy': 'trophy',
  'upload': 'upload',
  'user': 'user',
  'user-plus': 'user-plus',
  'users': 'users',
  'video': 'video',
  'x': 'xmark',
};

/**
 * Jeu `lucide:` conservé pour les plugins publiés avant Font Awesome : chaque ancien nom dessine l'icône
 * Font Awesome équivalente.
 */
export const LEGACY_ICONS: UiSvgIconSet = {
  kind: 'svg',
  name: 'lucide',
  icons: Object.fromEntries(Object.entries(LUCIDE_TO_FA).flatMap(([lucide, fa]) => {
    const icon = APP_ICONS.icons[fa];
    return icon ? [[lucide, icon]] : [];
  })),
};

/**
 * Nom complet (`fa:…`) d'une icône déclarée par nom court : menus, widgets et pages d'administration des plugins.
 * Accepte les anciens noms Lucide ; une icône inconnue devient la pièce de puzzle.
 */
export function appIcon(name: string | null | undefined): string {
  if (name && APP_ICONS.icons[name]) return `fa:${name}`;
  const mapped = name ? LUCIDE_TO_FA[name] : undefined;
  return `fa:${mapped && APP_ICONS.icons[mapped] ? mapped : 'puzzle-piece'}`;
}
