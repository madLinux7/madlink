/**
 * HTTPS URLs with a hostname containing at least one label and a two-character
 * top-level domain. Supports subdomains, ports, paths, queries, and fragments.
 */
export const URL_REGEX =
  /^https:\/\/(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}(?::[0-9]{1,5})?(?:[/?#][^\s]*)?$/i
