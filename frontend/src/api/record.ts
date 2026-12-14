import * as z from 'zod/mini'

/**
 * A JSON object with string keys. PHP encodes an empty associative array as `[]`, so an empty list is accepted and
 * read as `{}`; any other list is still refused. Use this instead of `z.record(z.string(), …)` for every map the
 * backend sends.
 */
export function record<Value extends z.core.SomeType>(value: Value) {
  const map = z.record(z.string(), value)
  const emptyList = z.pipe(z.array(z.never()), z.transform((): z.output<typeof map> => ({})))
  return z.union([map, emptyList])
}
