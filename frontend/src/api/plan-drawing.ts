import * as z from 'zod/mini'

/** The drawing of an irrigation plan as geometry in metres (Melding: TAK-0366): on the work order, and for the customer after acceptance. */
export const planDrawingSchema = z.object({
  areas: z.array(z.object({ type: z.string(), points: z.array(z.tuple([z.number(), z.number()])) })),
  elements: z.array(z.object({ kind: z.string(), x: z.number(), y: z.number() })),
  heads: z.array(z.object({ nr: z.int(), x: z.number(), y: z.number(), r: z.number(), arc: z.number(), start: z.number() })),
})
export type PlanDrawing = z.infer<typeof planDrawingSchema>
