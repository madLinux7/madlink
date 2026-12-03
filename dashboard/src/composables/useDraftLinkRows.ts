import { ref, watch } from 'vue'
import { usePageDraftStore } from '@/stores/pageDraft'
import type { SocialLink } from '@/types'

type LinkRow = SocialLink & { _id: string }

function sameLinks(left: SocialLink[], right: SocialLink[]) {
  return (
    left.length === right.length &&
    left.every(
      (link, index) => link.platform === right[index].platform && link.url === right[index].url,
    )
  )
}

export function useDraftLinkRows(
  field: 'social_links' | 'support_links',
  defaultPlatform: string,
  urls?: { fromDraft: (link: SocialLink) => string; toDraft: (link: SocialLink) => string },
) {
  const draft = usePageDraftStore()
  const links = ref<LinkRow[]>([])

  function displayLinks(stored: SocialLink[]) {
    return stored.map((link) => ({
      platform: link.platform,
      url: urls?.fromDraft(link) ?? link.url,
    }))
  }

  function setDisplayLinks(incoming: SocialLink[]) {
    if (sameLinks(incoming, links.value)) return
    links.value = incoming.map((link, index) => ({
      ...link,
      _id: links.value[index]?._id ?? crypto.randomUUID(),
    }))
  }

  watch(
    () => draft.page?.[field],
    (stored) => setDisplayLinks(displayLinks(stored ?? [])),
    {
      immediate: true,
      flush: 'sync',
    },
  )

  watch(
    links,
    (rows) => {
      const stored = draft.page?.[field] ?? []
      const displayed = displayLinks(stored)
      if (sameLinks(rows, displayed)) return
      const outgoing = rows.map((link) => ({
        platform: link.platform,
        url: urls?.toDraft(link) ?? link.url,
      }))
      if (sameLinks(outgoing, stored)) setDisplayLinks(displayed)
      else draft.patchPage({ [field]: outgoing })
    },
    { deep: true },
  )

  function addLink() {
    links.value.push({ _id: crypto.randomUUID(), platform: defaultPlatform, url: '' })
  }

  function removeLink(index: number) {
    links.value.splice(index, 1)
  }

  function moveLink(index: number, offset: -1 | 1) {
    const destination = index + offset
    if (destination < 0 || destination >= links.value.length) return
    const [link] = links.value.splice(index, 1)
    links.value.splice(destination, 0, link)
  }

  return { links, addLink, removeLink, moveLink }
}
