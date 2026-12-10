=== Tributia Recargo de Equivalencia for WooCommerce ===
Contributors: dozish16
Tags: recargo de equivalencia, iva, spain, tax, b2b
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Charges the Spanish equivalence surcharge (recargo de equivalencia) to retailers in that VAT regime, as a separate WooCommerce tax.

== Description ==

Part of **Tributia**, a family of free tax plugins for Spanish WooCommerce stores.

Spanish retailers in the **equivalence surcharge regime** (régimen especial del recargo de equivalencia) must be charged, on top of VAT, a surcharge that the supplier shows separately on the invoice. This plugin does it inside WooCommerce, as a real tax line.

= Features =

* Default rates from art. 161 of the Spanish VAT law, all editable: **5.2 %** (VAT 21 %), **1.4 %** (VAT 10 %), **0.5 %** (VAT 4 %), **1.75 %** (tobacco), **0 %** (VAT 0 %).
* **Table by tax class**: each WooCommerce tax class gets the surcharge of its VAT rate automatically, and you can type a different one.
* **Who pays it**: customers with the role "Cliente con recargo de equivalencia", with a checkbox in their user profile, and (optional, off by default) buyers who tick "I am a retailer in the equivalence surcharge regime" at checkout. Each method can be switched on or off.
* **Valid tax ID required**: a valid Spanish NIF, NIE or CIF of an allowed entity type. Works with the free "Tributia Datos fiscales: NIF, CIF y NIE for WooCommerce" plugin or on its own (tax ID field in the user profile).
* **Separate tax line** in cart, checkout (classic and block), orders, e-mails, refunds and PDF invoice plugins: "Recargo de equivalencia 5,2 %".
* Same base as VAT, **shipping included**, with the VAT rate of shipping.
* Works with prices entered **with or without VAT**: a 121 € product (VAT included) costs 126.20 € to a customer in the regime.
* **Only in the peninsula and the Balearic Islands**: never in the Canary Islands, Ceuta or Melilla.
* **Order edits**: recalculating an order in the admin keeps what was charged at checkout.
* **Report**: surcharge collected by period (month, quarter, year or dates) and rate, with refunds subtracted.
* Customers outside the regime see **no change at all**.
* Safe by design: the plugin's tax rates use the country code "ZZ", so WooCommerce never applies them on its own. If the plugin is deactivated, nobody is charged the surcharge by mistake.
* Compatible with **HPOS** (high-performance order storage).
* **In every language of Spain**: Spanish, Catalan, Valencian, Galician, Basque, Aranese and Aragonese. Each user sees the admin in the language of their profile (Users → Profile → Language); customers see the language of the site.

= Legal notice =

This tool helps you apply taxes in WooCommerce, but it does not replace the advice of a tax adviser. Review the settings with your adviser.

= Privacy =

* The plugin **does not send data to third parties**: no external services, no telemetry, no usage tracking.
* It stores, in your database only, whether a customer is in the regime and, if you type it, their tax ID.

= Other Tributia plugins (free) =

* Tributia Datos fiscales: NIF, CIF y NIE for WooCommerce.
* Tributia Canarias, Ceuta y Melilla (IGIC and IPSI) for WooCommerce.
* Tributia Exportación para la gestoría for WooCommerce (sales invoice book and tax summary).

== Installation ==

1. Install and activate WooCommerce (8.0 or later) and enable taxes (WooCommerce → Settings → General → "Enable tax rates and calculations").
2. Make sure your Spanish VAT rates exist in WooCommerce → Settings → Tax (for example 21 % standard, 10 % reduced, 4 % super-reduced).
3. Install and activate this plugin.
4. Review WooCommerce → Settings → Equivalence surcharge.
5. Mark your retail customers: give them the role "Cliente con recargo de equivalencia" or tick the box in their user profile, and check that they have a valid tax ID.

== Frequently Asked Questions ==

= Where can I get help? =

Use the support forum of the plugin on WordPress.org or write to soporte.plugins.online@gmail.com.

= Who is in the equivalence surcharge regime? =

As a general rule, retailers (comerciantes minoristas) who are individuals (personas físicas) or entities under "atribución de rentas" (such as comunidades de bienes) and sell goods to final consumers without transforming them. Companies (sociedades) are not in this regime. Your customer must tell you that they are in it. Check each case with your adviser.

= How do I mark a customer as being in the regime? =

In Users → edit the customer: either change their role to "Cliente con recargo de equivalencia" or tick "This customer is a retailer in the equivalence surcharge regime". The same screen shows whether the surcharge applies and why not if it does not (no tax ID, invalid tax ID, company CIF...).

= Why does a customer with the role not get the surcharge? =

The surcharge needs a valid Spanish tax ID and an address in the peninsula or the Balearic Islands. By default only NIF, NIE and CIF of types E and J are accepted, because companies cannot be in the regime; you can change the allowed CIF types in the settings.

= Can guests or new customers tick a box at checkout? =

Yes, if you enable it in the settings (it is off by default). The buyer ticks "I am a retailer in the equivalence surcharge regime" in the classic or block checkout, the totals are updated at once, and the order cannot be placed without a tax ID valid for the regime. The declaration is saved in the order.

= Does it apply in the Canary Islands, Ceuta or Melilla? =

No. VAT does not apply there, so there is no surcharge either.

= What happens with refunds? =

The surcharge is a normal WooCommerce tax line, so refunds include it like VAT. The report subtracts refunds on their own date.

= What happens if I deactivate or delete the plugin? =

While the plugin is deactivated nobody is charged the surcharge. Its tax rates (country "ZZ") stay in your tax tables because WooCommerce never applies them on its own, and refunds of earlier orders need them to keep their surcharge line. They are removed when you delete the plugin. Orders keep their surcharge lines (they are fiscal records of your store) and are never modified.

= Why are there several "ZZ" rates for the same tax class? =

When you change a surcharge percentage, the plugin creates a new rate and keeps the old one, so earlier orders and their refunds keep the percentage they were charged with. Only the current one is applied.

= What is the tax rate with country "ZZ" in my tax tables? =

It is the surcharge rate managed by the plugin. "ZZ" never matches a real address, so WooCommerce never applies it on its own; the plugin adds it only for customers in the regime. Do not edit it.

== Screenshots ==

1. Cart of a customer in the regime with VAT and surcharge lines.
2. Order in the admin with the surcharge tax line.
3. Settings: default rates and table by tax class.
4. Customer profile: regime checkbox and status.
5. Report of surcharge collected by quarter.

== Changelog ==

= 1.0.0 =
* First release: equivalence surcharge as a separate WooCommerce tax, rates by tax class, role, profile and checkout checkbox, peninsula and Balearic Islands only, order recalculation and report by period.
* The VAT rate of each class is read from the rate for the whole of Spain, never from a rate limited to a province or postcode (for example the Canary Islands at 0 %).
* Refunds of earlier orders keep their surcharge after deactivating the plugin or changing a percentage.
* The tax ID the store types in the customer profile takes priority, so customers cannot leave the regime by editing their own tax ID; an order note warns when a marked customer is not charged because of their tax ID.
* The checkout declaration never applies to orders created or recalculated in the admin.
* Faster surcharge report (cached until an order changes).
