# SimpleSearch Plus for MODX

Подробная документация компонента на русском языке: [`core/components/simplesearch/docs/readme.txt`](core/components/simplesearch/docs/readme.txt).

![SimpleSearchPlus version](https://img.shields.io/badge/version-1.0.0--beta-blue.svg) ![MODX version requirements](https://img.shields.io/badge/modx%20version%20requirement-3.0%2B-brightgreen.svg)

## Installation
Simply install it through the top menu ```Extras > Installer``` and search for ```SimpleSearchPlus```. Install it from there. After installing it, it is recommended to clear your MODX cache, through the top menu ```Manage > Clear Cache```.

## Upgrade risks
This is currently alpha software and is only compatible with MODX 3.x and higher. This has been tested on basic search queries, but you may encounter problems with more advanced setups. 

## Autosuggest
A processor has been provided for retrieving a list of search suggestions based on a Template Variable containing a comma delimited list of search terms. 
You can configure the TV to use by setting `simplesearch.autosuggest_tv`, which can either be the TV name or id.

You can use the example (requires jQuery) code below for retrieving a list of search suggestions.

```javascript
$('.simplesearch-search-form input[type="text"]').on('keyup', function () {
    var value = $(this).val();

    $.ajax({
        url         : '/assets/components/simplesearch/connector.php?action=web/autosuggestions&search=' + value,
        dataType    : 'JSON',
        complete    : function (result) {
            console.log(result.results);
        }
    });
});
```

## Live AJAX search (no jQuery)

`SimpleSearchForm` can progressively enhance a search form with live results. It is off by default; enable it per form:

```text
[[!SimpleSearchForm? &landing=`[[*id]]` &ajax=`1` &ajaxMinChars=`3` &ajaxDelay=`250`]]
```

The bundled form chunk loads `assets/components/simplesearch/web/simplesearch-ajax.js` only when `ajax` is enabled. The script uses native `fetch`, waits for the configured minimum query length, and replaces the results fragment returned by the landing page. The standard `SimpleSearch` output is automatically wrapped in `[data-simplesearch-results]`. If using a custom fragment, set `ajaxResultsSelector` to its CSS selector. Custom form chunks should retain the form's `data-simplesearch-*` attributes (or initialize the script themselves).

This is an enhancement, not a replacement for normal form submission: users still get server-rendered search results if JavaScript is unavailable. The configured results selector must also exist on the page containing the form; the response from the landing page must include the same selector.

## MiniShop3 fields and options

When MiniShop3 is installed, the standard SQL driver can search product data fields and selected option values. Set `productFields` and `productOptions` on `SimpleSearch`:

```text
[[!SimpleSearch?
  &productFields=`article,tags,made_in`
  &productOptions=`color,size`
]]
```

Product data is searched through MiniShop3's product data table and option values through the selected option keys. Defaults for package-generated calls include `article,tags`; use an empty value to disable product field searching. Product field values and MiniShop3's option values are included in product result arrays/chunks by MiniShop3. When MiniShop3 fields or options are enabled, the driver uses partial matching even if `searchStyle=match` is set, because MiniShop3 columns do not necessarily have FULLTEXT indexes. On sites without MiniShop3, the optional integration is ignored and no MiniShop3 dependency is loaded.

## Building an installable transport package

The transport builder uses an installed MODX 3 site as its package-building environment. Set `MODX_ROOT` to the directory containing that site's `config.core.php`, then run from the repository root:

```sh
MODX_ROOT=/path/to/modx php _build/build.transport.php
```

Or pass `--modx-root=/path/to/modx`. The generated archive is written to the ignored `_packages/` directory. The builder packages component and asset files, the namespace, chunks, snippets with their property definitions from `_build/gpm.yaml`, and system settings. See the Russian component manual at [`core/components/simplesearch/docs/readme.txt`](core/components/simplesearch/docs/readme.txt).

## Bugs and feature requests
We value your feedback, feature requests and bug reports. Please issue them on [Github](https://github.com/modxcms/SimpleSearch/issues/new)..

Need help? [Contact MODX Help Desk](mailto:help@modx.com)
