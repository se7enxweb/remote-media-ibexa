const fs = require('fs');
const path = require('path');

// Ibexa 5 builds CKEditor from the ckeditor5 package, Ibexa 4.6 from the separate @ckeditor/ckeditor5-* packages
const ckeditor5Path = path.resolve('./public/bundles/ibexaadminuiassets/vendors/ckeditor5');

module.exports = (ibexaConfig, ibexaConfigManager) => {
    ibexaConfig.resolve.alias['@netgen-remote-media'] = path.resolve('./vendor/netgen/remote-media-bundle');

    /**
     * The NGRM plugin imports @ckeditor/ckeditor5-core, -ui, -utils and -widget, which would bundle a second copy
     * of CKEditor on Ibexa 5. The aliases go first, the @ckeditor alias of Ibexa would match these modules otherwise.
     */
    if (fs.existsSync(ckeditor5Path)) {
        const ckeditor5Aliases = Object.fromEntries(
            ['core', 'ui', 'utils', 'widget'].map((module) => [`@ckeditor/ckeditor5-${module}$`, ckeditor5Path]),
        );

        ibexaConfig.resolve.alias = { ...ckeditor5Aliases, ...ibexaConfig.resolve.alias };
    }

    /** CKEditor5 plugin */
    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-richtext-onlineeditor-js',
        newItems: [path.resolve(__dirname, '../public/admin/richtext.ckeditor-plugins.js')],
    });
};
