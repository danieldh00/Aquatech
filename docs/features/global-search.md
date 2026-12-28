# Zoeken in de zijbalk
One search box in the sidebar finds customers, quotes, sales orders, work orders, invoices, articles, purchase orders, inbound shipments and suppliers.
Where: frontend/src/components/SidebarSearch.vue, backend/app/Domains/Dashboard/GlobalSearch.php

- Every group needs the right and the module of its own screen and stays within the own organisation. A group without them is not in the answer.
- Sales orders (Melding: TAK-0545): number and name, right `verkooporders.inzien`, module `webshop`. Archived orders are found too, like archived quotes and work orders.
- Purchase orders (number, supplier reference), inbound shipments (number, container, BL) and suppliers (name, code; not archived): right `inkoop.inzien`, module `voorraad`. A supplier has no screen of its own, so a hit opens the list Leveranciers with that name.
