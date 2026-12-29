/* Blocks for the editor. Written without a build step: this is the source. */
( function ( blocks, element, blockEditor, components, ssr, i18n ) {
    var el = element.createElement;
    var T = window.studiobarisBlockTexts || {};
    var __ = function ( s ) { return T[ s ] || s; };
    var Fragment = element.Fragment;
    var InspectorControls = blockEditor.InspectorControls;
    var PanelBody = components.PanelBody;
    var RangeControl = components.RangeControl;
    var SelectControl = components.SelectControl;
    var ServerSideRender = ssr;

    blocks.registerBlockType( 'studiobaris/projecten', {
        title: __( 'StudioBaris projects' ),
        description: __( 'Shows your StudioBaris projects with before and after photos.' ),
        icon: 'portfolio',
        category: 'widgets',
        attributes: {
            limit:  { type: 'number', default: 12 },
            link:   { type: 'string', default: '' },
            layout: { type: 'string', default: 'grid' },
            view:   { type: 'string', default: 'full' }
        },
        edit: function ( props ) {
            var a = props.attributes;
            return el( Fragment, {},
                el( InspectorControls, {},
                    el( PanelBody, { title: __( 'Projects' ), initialOpen: true },
                        el( RangeControl, { label: __( 'Number' ), value: a.limit, min: 1, max: 50, onChange: function ( v ) { props.setAttributes( { limit: v } ); } } ),
                        el( SelectControl, { label: __( 'Layout' ), value: a.layout, options: [ { label: __( 'Grid' ), value: 'grid' }, { label: __( 'List' ), value: 'list' } ], onChange: function ( v ) { props.setAttributes( { layout: v } ); } } ),
                        el( SelectControl, { label: __( 'Style' ), value: a.view, options: [ { label: __( 'Full (before/after)' ), value: 'full' }, { label: __( 'Compact' ), value: 'compact' } ], onChange: function ( v ) { props.setAttributes( { view: v } ); } } )
                    )
                ),
                el( ServerSideRender, { block: 'studiobaris/projecten', attributes: a } )
            );
        },
        save: function () { return null; }
    } );

    blocks.registerBlockType( 'studiobaris/reviews', {
        title: __( 'StudioBaris reviews' ),
        description: __( 'Shows your StudioBaris reviews.' ),
        icon: 'star-filled',
        category: 'widgets',
        attributes: {
            limit: { type: 'number', default: 5 },
            kop:   { type: 'string', default: '' }
        },
        edit: function ( props ) {
            var a = props.attributes;
            return el( Fragment, {},
                el( InspectorControls, {},
                    el( PanelBody, { title: __( 'Reviews' ), initialOpen: true },
                        el( RangeControl, { label: __( 'Number' ), value: a.limit, min: 1, max: 50, onChange: function ( v ) { props.setAttributes( { limit: v } ); } } )
                    )
                ),
                el( ServerSideRender, { block: 'studiobaris/reviews', attributes: a } )
            );
        },
        save: function () { return null; }
    } );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
