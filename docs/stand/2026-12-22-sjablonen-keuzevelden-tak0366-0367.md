# Installation templates with choice fields, and lost plan hours (Melding: TAK-0366, TAK-0367)

1. **Done:** choice fields in a template, combinations in a post, times per article edited from the template; plan hours of a part
   outside the own assortment stay on the quote with the warning about missing installation times. No migration: all in the jsonb of ADR 0172.
2. **Choices of the builder:** "Past bij" is the only source for what fits (not the sprinkler library of the planner); the list of the
   other article must hold the chosen one. After another sprinkler a part that no longer fits becomes the default, the only fitting
   article, or "Nog kiezen". A template with choice fields has no fixed price. A field offers at most 300 articles.
3. **For the owner:** fill in the "Past bij" lists of nozzles and couplings and the installation times of the sprinklers.
