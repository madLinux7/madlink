import type { MarketplaceTheme } from '@/api/themeMarketplace'

export function cardMetadata(theme: MarketplaceTheme) {
  return (
    theme.installed ??
    theme.versions.reduce<(typeof theme.versions)[number] | null>(
      (latest, version) =>
        !latest || version.theme_version > latest.theme_version ? version : latest,
      null,
    )
  )
}
