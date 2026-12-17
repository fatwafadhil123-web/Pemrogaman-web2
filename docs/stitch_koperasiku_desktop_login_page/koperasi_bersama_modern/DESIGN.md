---
name: Koperasi Bersama Modern
colors:
  surface: '#f8f9ff'
  surface-dim: '#cbdbf5'
  surface-bright: '#f8f9ff'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#eff4ff'
  surface-container: '#e5eeff'
  surface-container-high: '#dce9ff'
  surface-container-highest: '#d3e4fe'
  on-surface: '#0b1c30'
  on-surface-variant: '#3e4947'
  inverse-surface: '#213145'
  inverse-on-surface: '#eaf1ff'
  outline: '#6e7977'
  outline-variant: '#bdc9c6'
  surface-tint: '#006a63'
  primary: '#005c55'
  on-primary: '#ffffff'
  primary-container: '#0f766e'
  on-primary-container: '#a3faef'
  inverse-primary: '#80d5cb'
  secondary: '#855300'
  on-secondary: '#ffffff'
  secondary-container: '#fea619'
  on-secondary-container: '#684000'
  tertiary: '#005584'
  on-tertiary: '#ffffff'
  tertiary-container: '#136ea6'
  on-tertiary-container: '#daebff'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#9cf2e8'
  primary-fixed-dim: '#80d5cb'
  on-primary-fixed: '#00201d'
  on-primary-fixed-variant: '#00504a'
  secondary-fixed: '#ffddb8'
  secondary-fixed-dim: '#ffb95f'
  on-secondary-fixed: '#2a1700'
  on-secondary-fixed-variant: '#653e00'
  tertiary-fixed: '#cde5ff'
  tertiary-fixed-dim: '#94ccff'
  on-tertiary-fixed: '#001d32'
  on-tertiary-fixed-variant: '#004b74'
  background: '#f8f9ff'
  on-background: '#0b1c30'
  surface-variant: '#d3e4fe'
typography:
  display-lg:
    fontFamily: Roboto Flex
    fontSize: 57px
    fontWeight: '400'
    lineHeight: 64px
    letterSpacing: -0.25px
  headline-lg:
    fontFamily: Roboto Flex
    fontSize: 32px
    fontWeight: '600'
    lineHeight: 40px
    letterSpacing: 0px
  headline-md:
    fontFamily: Roboto Flex
    fontSize: 28px
    fontWeight: '600'
    lineHeight: 36px
    letterSpacing: 0px
  headline-sm:
    fontFamily: Roboto Flex
    fontSize: 24px
    fontWeight: '600'
    lineHeight: 32px
    letterSpacing: 0px
  title-lg:
    fontFamily: Roboto Flex
    fontSize: 22px
    fontWeight: '500'
    lineHeight: 28px
    letterSpacing: 0px
  title-md:
    fontFamily: Roboto Flex
    fontSize: 16px
    fontWeight: '600'
    lineHeight: 24px
    letterSpacing: 0.15px
  title-sm:
    fontFamily: Roboto Flex
    fontSize: 14px
    fontWeight: '600'
    lineHeight: 20px
    letterSpacing: 0.1px
  body-lg:
    fontFamily: Roboto Flex
    fontSize: 16px
    fontWeight: '400'
    lineHeight: 24px
    letterSpacing: 0.5px
  body-md:
    fontFamily: Roboto Flex
    fontSize: 14px
    fontWeight: '400'
    lineHeight: 20px
    letterSpacing: 0.25px
  body-sm:
    fontFamily: Roboto Flex
    fontSize: 12px
    fontWeight: '400'
    lineHeight: 16px
    letterSpacing: 0.4px
  label-lg:
    fontFamily: Roboto Flex
    fontSize: 14px
    fontWeight: '500'
    lineHeight: 20px
    letterSpacing: 0.1px
  label-md:
    fontFamily: Roboto Flex
    fontSize: 12px
    fontWeight: '500'
    lineHeight: 16px
    letterSpacing: 0.5px
  label-sm:
    fontFamily: Roboto Flex
    fontSize: 11px
    fontWeight: '500'
    lineHeight: 16px
    letterSpacing: 0.5px
rounded:
  sm: 0.25rem
  DEFAULT: 0.5rem
  md: 0.75rem
  lg: 1rem
  xl: 1.5rem
  full: 9999px
spacing:
  gutter: 1.5rem
  margin: 2rem
  space-xs: 0.25rem
  space-sm: 0.5rem
  space-md: 1rem
  space-lg: 1.5rem
  space-xl: 2rem
---

## Brand & Style

This design system embodies the ethos of modern Indonesian cooperative finance (*koperasi simpan pinjam*): communal trust (*gotong royong*), transparency, financial prudence, and operational clarity. It merges the structure of Material Design 3 with modern enterprise dashboard aesthetics.

The visual style is **Corporate / Modern** anchored in tonal depth, clean tabular layouts, and clear visual hierarchy. It balances institutional trustworthiness with contemporary accessibility, instilling confidence in both cooperative administrators (*pengurus*) and member participants (*anggota koperasi*).

## Colors

The palette grounds high-stakes cooperative financial data in calm, authoritative, and legible tones:

- **Primary (`#0F766E`)**: A deep, reassuring teal representing financial integrity, stability, and growth. Used for primary interactive triggers, active navigation states, and key financial summaries.
- **Secondary (`#F59E0B`)**: Warm Indonesian amber reflecting vitality and mutual prosperity. Used for pending actions, loan application badges, notifications, and balance highlights.
- **Tertiary (`#0369A1`)**: An institutional blue reserved for secondary administrative markers, audited tags, and operational metadata.
- **Neutral Canvas**: 
  - `background`: `#F5F7F6` (soft cool tinted surface to reduce screen glare during extended ledger reviews)
  - `surface`: `#FFFFFF` (elevated cards, data grids, modal dialogs)
  - `surface-variant`: `#E6ECE9` (table headers, subtle borders, inactive toggle tracks)
  - `on-surface`: `#131F1D` (high-contrast text for critical financial figures)
  - `outline`: `#CBD5E1` (MD3 input field borders, structural card outlines)
- **Status Semantics**:
  - `error`: `#DC2626` (overdue installments, failed disbursements, rejection markers)
  - `success`: `#059669` (paid installments, approved loans)

## Typography

Typography prioritizes tabular clarity and administrative legibility. Built on `Roboto Flex`, all numerical entries utilize tabular numbers (`font-variant-numeric: tabular-nums`) to align Rupiah currency listings, interest calculations, and transaction records vertically.

- **Display & Headlines**: Used for aggregate financial balances (e.g., total *Simpanan Wajib*, *Simpanan Pokok*, and loan disbursements).
- **Titles**: Designate card section headers, modal titles, and navigation group banners.
- **Body**: Delivers high readability for loan terms, repayment conditions, and audit logs.
- **Labels**: Standardize form field floating hints, data table headers (*Nama Anggota*, *Nomor Pokok*, *Sisa Pinjaman*), and state chips.

## Layout & Spacing

The layout is built for 1440px desktop screens using a 12-column responsive fluid grid with 24px (1.5rem) gutters and 32px (2rem) page margins. 

- **Sidebar Navigation**: Fixed 280px left rail housing cooperative modules (*Buku Kas*, *Simpanan*, *Pinjaman*, *Anggota*, *Laporan SHU*).
- **Content Area**: Fluid span adapting up to 1440px desktop boundary, collapsing columns smoothly for split-screen ledger auditing.
- **Rhythm**: All paddings and layout margins conform to an 8px baseline rhythm (4px for tight form controls and chips).

## Elevation & Depth

This design system combines subtle ambient shadows with tonal surface layering following Material Design 3 guidelines:

- **Level 0 (Flat)**: `box-shadow: none;` — Canvas background (`#F5F7F6`) and embedded data tables.
- **Level 1 (Card Default)**: `box-shadow: 0px 1px 3px 1px rgba(15, 118, 110, 0.08), 0px 1px 2px 0px rgba(0, 0, 0, 0.06);` — Standard content cards, data panels, summary balance widgets.
- **Level 2 (Hover / Filter Bars)**: `box-shadow: 0px 2px 6px 2px rgba(15, 118, 110, 0.10), 0px 1px 2px 0px rgba(0, 0, 0, 0.08);` — Hovered rows, floating search bars, elevated dropdown menus.
- **Level 3 (Modals / Drawers)**: `box-shadow: 0px 4px 12px 3px rgba(15, 118, 110, 0.12), 0px 1px 3px 0px rgba(0, 0, 0, 0.12);` — Loan approval dialogs, member registration drawers, export sheets.

Shadows carry a faint primary teal undertone (`rgba(15, 118, 110, ...)`) rather than sterile neutral black, reinforcing cohesive ambient warmth.

## Shapes

The geometric signature uses 12px corner radii for elevated surfaces:

- **Standard Cards & Modals**: 12px (`rounded-xl` equivalent in this configuration) for a modern, approachable feel.
- **Input Fields & Outlined Controls**: 12px to match surface container curvature.
- **Buttons**: 12px for regular filled actions; full pill (`9999px`) reserved only for filter chips and small status badges.
- **Data Tables**: Outer container at 12px with hidden overflow; internal cells maintain crisp, non-rounded division lines.

## Components

### Buttons
- **Filled Button (Primary)**: Background `#0F766E`, text `#FFFFFF`, 12px border radius, 40px height, label `label-lg`. Padding: 16px horizontal (24px without icon). Active ripple effect with light primary overlay.
- **Secondary / Action Button**: Background `#F59E0B`, text `#FFFFFF` (or `#78350F` depending on contrast requirements), used for urgent tasks like *Persetujuan Pinjaman* (Loan Approval).
- **Outlined Button**: 1px border `#0F766E`, text `#0F766E`, background transparent; switches to 8% primary tint on hover.
- **Text Button**: Borderless, text `#0F766E`, padding 8px horizontal, used for table row actions like *Lihat Detail*.

### Input Fields (Outlined Text Fields)
- Height: 56px with 12px border radius.
- Default state: 1px border `#CBD5E1`, background `#FFFFFF`.
- Focused state: 2px border `#0F766E`, floating label scaled to `label-sm` with text `#0F766E`.
- Floating label: Transitions between body-md resting inside and label-sm floating on the top border cutout.
- Leading icon: Material Symbols (e.g., `attach_money`, `person`, `badge`, `calendar_today`) in `#64748B`.
- Currency prefix: Locked leading adornment "Rp" in `title-sm` with neutral `#64748B`.
- Error state: 2px border `#DC2626`, helper text in `#DC2626` using `body-sm`.

### Checkboxes & Radio Buttons
- Checkbox: 18x18px container, 4px rounded radius. Unchecked: 2px border `#64748B`. Checked: Fill `#0F766E` with white checkmark icon.
- Radio Button: Outer ring 20px diameter, `#0F766E` when selected with an 8px solid center dot.

### Chips & Badges
- Status Chips: 32px height, fully rounded (pill), 12px horizontal padding.
  - *Lunas* (Paid): Background `#ECFDF5`, text `#065F46`, border `#A7F3D0`.
  - *Menunggu* (Pending): Background `#FFFBEB`, text `#92400E`, border `#FDE68A`.
  - *Terlambat* (Overdue): Background `#FEF2F2`, text `#991B1B`, border `#FECACA`.

### Cards & Ledger Tables
- **Cards**: Background `#FFFFFF`, border-radius 12px, border 1px solid `#E6ECE9`, Level 1 ambient elevation. Content padding 24px (`space-lg`).
- **Data Table**:
  - Header: Background `#E6ECE9`, typography `label-md` uppercase, text `#131F1D`, 44px height.
  - Data Rows: 52px height, 1px bottom border `#E6ECE9`, hover state `#F5F7F6`. Tabular numerical formatting for all balance and nominal columns.