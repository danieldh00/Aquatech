import { ref } from 'vue'

import { fetchSiteImages, uploadSiteImage } from '@/api/website'
import { smallPhoto } from '@/website/site/shrink-photo'

/** The images of the website, kept while the app is open: the list is long and every photo field uses it. Newest first. */
export const siteImages = ref<string[]>([])

export async function loadSiteImages(): Promise<void> {
  siteImages.value = await fetchSiteImages()
}

/** Makes a photo light enough for the website and adds it; gives its path. */
export async function addSiteImage(file: File): Promise<string> {
  const path = await uploadSiteImage(await smallPhoto(file, true))
  siteImages.value = [path, ...siteImages.value]
  return path
}

export const imageUrl = (path: string): string => (path === '' ? '' : `/storage/${path}`)

/** The name of an image without the folder and the times the old site put in front. */
export const nameOf = (path: string): string => path.replace(/^images\/(?:\d{9,}_)*/, '')
