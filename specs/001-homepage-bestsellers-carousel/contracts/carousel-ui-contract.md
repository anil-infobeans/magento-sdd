# Contract: Best Sellers Carousel UI

**Feature**: [spec.md](../spec.md) | **Plan**: [plan.md](../plan/plan.md)

This contract defines the storefront-facing surface of the feature: where the section is mounted, the markup hooks tests rely on, and the behavior of the controls. It is the reference for layout, template, styling, JavaScript, and functional tests.

## Mount Point

| Item | Value |
|---|---|
| Page | Storefront home page only (layout handle `cms_index_index`) |
| Container | `content`, inserted directly after the `cms_page` block |
| Block name | `icc.home.bestsellers` |
| Rendered when | At least one eligible product exists for the current store view (BSC-019) |

## Markup Contract

```text
section.icc-bestsellers   [aria-roledescription="carousel"] [aria-labelledby=<heading id>]
  h2.icc-bestsellers__title            "Best Sellers" (translatable)
  div.icc-bestsellers__viewport
    ul.icc-bestsellers__track          [aria-live="off" | "polite"]
      li.icc-bestsellers__slide        [role="group"] [aria-label="<n> of <total>"]
        a.icc-bestsellers__image-link  (product URL)
        a.icc-bestsellers__name        (product URL)
        div.icc-bestsellers__price     (Magento price HTML)
  button.icc-bestsellers__prev         [type="button"] [aria-label="Previous products"]
  button.icc-bestsellers__next         [type="button"] [aria-label="Next products"]
```

- All visible text and accessible labels pass through Magento translation (BSC-NFR-007, BSC-NFR-011).
- Product-supplied text is escaped on output (BSC-NFR-016).
- Cloned boundary slides carry `aria-hidden="true"` and no focusable children.
- The server renders up to six slides; the section is complete and usable without JavaScript apart from scrolling (BSC-020).
- Initialization is through a single `data-mage-init` attribute on the section naming the carousel widget and its options.

## Widget Options

| Option | Default | Meaning |
|---|---|---|
| `interval` | 5000 | Milliseconds between automatic advances (BSC-013) |
| `breakpoints` | `{1024: 3, 640: 2, 0: 1}` | Minimum viewport width to visible slide count (BSC-009, BSC-017) |

## Behavior Contract

| Behavior | Rule | Requirement |
|---|---|---|
| Next button | Advances one slide, wraps from last to first | BSC-011, BSC-012 |
| Previous button | Moves back one slide, wraps from first to last | BSC-011, BSC-012 |
| Keyboard | Buttons are reachable by Tab and activated by Enter or Space | BSC-010, BSC-NFR-006 |
| Auto scroll | One slide per interval, loops indefinitely | BSC-013 |
| Pause | Pointer over the section or focus inside it pauses; leaving resumes | BSC-014 |
| Restart | Button activation restarts the full interval | BSC-015 |
| Reduced motion | `prefers-reduced-motion: reduce` disables auto scroll; buttons still work | BSC-016 |
| Not enough products | Slide count at or below visible count hides buttons and disables auto scroll | BSC-018 |
| Rapid presses | Each press moves exactly one slide; state never becomes blank | Spec edge case |

## Visual Contract

- Fonts, colors, spacing, and button styling follow the active Luma theme variables (BSC-NFR-013).
- Each slide reserves its image area with a fixed aspect ratio so image loading causes no layout shift (BSC-NFR-003).
- Product names are clamped to a fixed number of lines so slide heights stay equal.
- Controls and links show a visible focus indicator and meet the theme's contrast standard (BSC-NFR-006, BSC-NFR-010).
