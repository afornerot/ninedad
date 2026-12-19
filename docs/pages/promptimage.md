# Prompts d'illustration — plaquette Ninedad

Quatre visuels à générer, puis à déposer dans `docs/pages/img/` sous les noms indiqués
(quatre illustrations ; le logo `docs/pages/logo.png` existe déjà et peut être remplacé plus tard).
Charte Cadoles 2024 : bleu marine `#0F2F3F`, cyan `#6FC7E2`, azur `#329ACA`, orange `#FF974A`,
secondaires `#214DA9`, `#65C148`, `#FFEB3D`, `#FF2F17`, `#FB3199`.
Style : **illustration éditoriale vectorielle / flat** (pas de photographie), aplats de couleur,
lignes nettes, pas de dégradé, pas de texture photo, pas de verre dépoli.
**Aucun logo, aucune marque, aucun texte lisible, aucun visage reconnaissable.**

Négatif commun à tous les prompts :
`photo, photorealistic, realistic, photograph, 3d render, gradient, glossy, texture, logo, brand, trademark, apple, microsoft, google, wordmark, readable text, letters, numbers, watermark, signature, faces, people, blurry, noise, neon haze`

---

## 1. `docs/pages/img/hero-vote.jpg` — bandeau d'accueil

Format : **16:9**, 1600 × 900 minimum (1920 × 1080 recommandé), aplat de fond marine `#0F2F3F`.

```
Flat editorial vector illustration on a deep navy #0F2F3F background: a row of simplified paper cards or ballots being dropped into a clean geometric ballot box, a few floating cards suggesting proposals, subtle thin cyan #6FC7E2 outline paths connecting them, one orange #FF974A accent card and small orange checkmark. Geometric, minimal, institutional, friendly. Solid flat fills, crisp lines, no gradients, no shadows, no text, no logos, no people, no faces. Wide 16:9 composition with generous negative space on the left for a title.
```

## 2. `docs/pages/img/arguments-debate.jpg` — options & arguments

Format : **16:9**, 1280 × 720 minimum, fond surface sombre `#143B4D`.

```
Flat editorial vector illustration on a dark teal #143B4D background: two opposing speech bubbles balanced on a simple seesaw, one cyan #6FC7E2 bubble with a simple plus sign, one orange #FF974A bubble with a simple minus sign, geometric thin connecting lines, small abstract dots for participants. Balanced, calm, debate and dialogue metaphor. Solid flat fills, crisp lines, no gradients, no text, no logos, no people, no faces.
```

## 3. `docs/pages/img/vote-counting.jpg` — dépouillement du vote

Format : **16:9**, 1280 × 720 minimum, fond surface sombre `#143B4D`.

```
Flat editorial vector illustration on a dark teal #143B4D background: a simplified geometric ballot box with a slot, several flat rectangular ballots entering, and a small bar chart made of three to four flat bars in cyan #6FC7E2, azure #329ACA and a leading orange #FF974A bar, abstract only without readable numbers. Clean, orderly, civic. Solid flat fills, crisp lines, no gradients, no text, no logos, no people, no faces.
```

## 4. `docs/pages/img/timeline-trace.jpg` — traçabilité

Format : **16:9**, 1280 × 720 minimum, fond surface sombre `#143B4D`.

```
Flat editorial vector illustration on a dark teal #143B4D background: a horizontal timeline as a clean line with four circular markers, each marker linked to a small flat card above or below, cyan #6FC7E2 and azure #329ACA accents with the current step highlighted in orange #FF974A, thin connecting strokes, abstract markers only without numbers or words. Ordered, clear, archival feeling. Solid flat fills, crisp lines, no gradients, no text, no logos, no people, no faces.
```

---

## Intégration

Les images sont attendues aux emplacements existants dans `docs/pages/index.html` :

| Fichier | Emplacement | Cadre |
|---|---|---|
| `hero-vote.jpg` | bandeau d'accueil (fond) | 16:9 |
| `arguments-debate.jpg` | carte « Chaque option a ses raisons » | 16:9 |
| `vote-counting.jpg` | carte « Un résultat clair et daté » | 16:9 |
| `timeline-trace.jpg` | carte « Chaque étape laisse une trace » | 16:9 |

Les cadres recadrent en `object-fit: cover` : cadrer le sujet au centre.
Le texte du bandeau est posé à gauche sur un voile marine : garder la zone gauche calme.
