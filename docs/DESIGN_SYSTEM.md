# Design System Specification

## 1. Visual Direction

Enterprise Clinical Slate — clean, trustworthy, high-density, low-noise UI crafted for full-shift hospital staff and platform operators.

### Strictly Forbidden Anti-Patterns
- Purple/pink AI gradients
- Glassmorphism / backdrop blur overlays on cards
- Excessively rounded cards (`> 8px` on cards, `> 6px` on inputs)
- Oversized headings or decorative hero banners
- Decorative emojis in UI labels/headings/buttons
- Heavy drop shadows
- Color-only status indicators (every status indicator pairs color with explicit text and icon/dot)

## 2. Color Tokens & Verified WCAG 2.2 AA Contrast

| Token | Hex | Intended Pairing | Contrast Ratio | WCAG Status |
|---|---|---|---|---|
| `primary` | `#2563EB` | White `#FFFFFF` text on `#2563EB` | **5.17:1** | AA Pass (>= 4.5:1) |
| `primaryHover` | `#1D4ED8` | White `#FFFFFF` text on `#1D4ED8` | **6.70:1** | AA Pass |
| `primaryLight` | `#EFF6FF` | `#1D4ED8` text on `#EFF6FF` | **6.17:1** | AA Pass |
| `secondary` | `#475569` | On `#FFFFFF` / `#F6F8FB` | **7.58:1** / **7.10:1** | AAA Pass |
| `background` | `#F6F8FB` | App canvas | — | — |
| `surface` | `#FFFFFF` | Card / Table / Drawer surface | — | — |
| `textPrimary` | `#0F172A` | On `#FFFFFF` / `#F6F8FB` | **17.85:1** / **16.71:1** | AAA Pass |
| `textSecondary` | `#64748B` | On `#FFFFFF` (body/table meta) | **4.76:1** | AA Pass |
| `textSecondaryOnBg` | `#475569` | Secondary text over `#F6F8FB` | **7.10:1** | AA/AAA Pass (`#64748B` on `#F6F8FB` is 4.45:1, so use `#475569` over `#F6F8FB`) |
| `border` | `#E2E8F0` | Structural borders & dividers | — | — |
| `success` | `#15803D` | White on `#15803D`, or `#15803D` on `#DCFCE7` | **5.14:1** / **4.77:1** | AA Pass |
| `warning` | `#B45309` | `#92400E` on `#FEF3C7` | **6.57:1** | AA Pass |
| `error` | `#DC2626` | White on `#DC2626`, or `#B91C1C` on `#FEE2E2` | **4.83:1** / **5.86:1** | AA Pass |
| `info` | `#0369A1` | White on `#0369A1`, or `#0369A1` on `#E0F2FE` | **5.93:1** / **5.18:1** | AA Pass |

**Automated Enforcement**: `packages/design-tokens` includes a relative-luminance contrast calculator tested via Vitest, and the Hospital Profile & Branding UI warns administrators in real time if a custom tenant primary color fails WCAG AA (`4.5:1`) with white foreground text.

## 3. Typography (Inter)

- Page Title: `24px–26px` (`font-semibold`, `-0.015em` tracking, `line-height: 1.25`)
- Section Title: `16px–18px` (`font-semibold`, `line-height: 1.35`)
- Body / Standard Text: `14px` (`line-height: 1.5`)
- Data Table Cells: `13px–14px` (`tabular-nums` for numbers, IDs, currency, timestamps)
- Form Labels: `13px` (`font-medium`)
- Supporting / Helper Text: `12px`

## 4. 4px Spacing Grid & Layout Dimensions

- Sidebar width: `248px` expanded, `64px` collapsed
- Top Header height: `64px`
- Standard Input height: `40px` (`6px` radius)
- Standard Button height: `36px–40px` (`6px` radius)
- Card radius: `8px`, border `1px solid #E2E8F0`, minimal shadow (`0 1px 2px rgba(15, 23, 42, 0.04)`)
- Table Row height: `44px–48px`
