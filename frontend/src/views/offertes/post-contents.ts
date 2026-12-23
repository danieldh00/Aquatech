import type { PostContent } from '@/api/quote-installation'
import { formatQuantity } from '@/utils/quantity'

/** One row of the contents of a post as the customer reads it: "2,5 m Leiding". */
export function contentText(content: PostContent): string {
  return [formatQuantity(content.quantity), content.unit ?? '', content.name].filter((part) => part !== '').join(' ')
}
