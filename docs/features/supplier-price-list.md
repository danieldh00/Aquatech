# Prijslijst van leverancier
Import a supplier price list with discount and effective date; prices update on that date.
Where: frontend/src/components/purchasing/PriceListImportCard.vue, backend/app/Domains/Purchasing/PriceListImport.php, backend/app/Domains/Purchasing/DiscountRules.php
ADR: 0127
Waiting prices (TAK-0388): a newer list that confirms the current price withdraws a price that still waits, and the check says so; such a list can be saved without any new price. Order quantity and lead time wait with the price. Without a preferred supplier the article follows its first supplier, also for a later or typed price. An article with a wrong row counts as present in the list; archiving is only offered when no other supplier is linked. A net price above the gross price gets a warning.
A list may have 5000 rows. A price typed as text that can be read in two ways ("1.250") is refused with an explanation (TAK-0522).
A receipt after the list may change the price of the supplier again; a receipt of an order from before the list does not (TAK-0532).
A column "Fabrikantcode" never fills the Leverancierscode (TAK-0676), also not through the remembered or sent column choice: the check says that it is not read (`ignores_manufacturer_code`), and without another key column the list is refused with the advice to rename the column. "Leveranciersnummer" is not recognised by itself either: that is the number of the supplier. A remembered choice without the supplier code does not hide a column that is called "Leverancierscode" now.
