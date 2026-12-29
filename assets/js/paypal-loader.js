/**
 * Shows a loader over the PayPal button while EDD creates the PayPal order, i.e. between the click on the button and
 * PayPal's window showing the payment. EDD only shows its small #edd-paypal-spinner then. Once the buyer approved the
 * payment, EDD adds .edd-paypal-processing and shows its own overlay, so the loader goes.
 *
 * @see \Daan\EDD\BetterCheckout\PayPalLoader
 */
( function () {
    const strings = window.daanPayPalLoader || {};
    const SPINNER_ID = 'edd-paypal-spinner';
    const LOADER_CLASS = 'daan-paypal-loader';

    // PayPal's window shows the payment before this, but closing it (or an error) hides EDD's spinner again.
    const TIMEOUT = 15000;

    let timer = null;

    // Set when the timeout hid the loader, so it isn't shown again until EDD hides its spinner.
    let expired = false;

    function sync() {
        const spinner = document.getElementById( SPINNER_ID );
        const container = document.getElementById( 'edd-paypal-container' );
        const opening = spinner && container && spinner.style.display !== 'none' && ! spinner.closest( '.edd-paypal-processing' );
        const loader = container && container.querySelector( '.' + LOADER_CLASS );

        if ( ! opening ) {
            expired = false;
        }

        if ( opening && ! loader && ! expired ) {
            show( container );
        } else if ( ! opening && loader ) {
            hide( loader );
        }
    }

    /**
     * @param {HTMLElement} container
     */
    function show( container ) {
        const loader = document.createElement( 'div' );
        loader.className = LOADER_CLASS;
        loader.setAttribute( 'role', 'status' );

        const icon = document.createElement( 'span' );
        icon.className = LOADER_CLASS + '__spinner';
        loader.append( icon, document.createTextNode( strings.message || '' ) );

        container.classList.add( LOADER_CLASS + '-active' );
        container.append( loader );

        timer = setTimeout( () => {
            expired = true;
            hide( loader );
        }, TIMEOUT );
    }

    /**
     * @param {HTMLElement} loader
     */
    function hide( loader ) {
        clearTimeout( timer );
        loader.parentElement.classList.remove( LOADER_CLASS + '-active' );
        loader.remove();
    }

    // EDD re-renders the payment fields when the gateway changes, so watch the form, not the spinner itself.
    new MutationObserver( sync ).observe( document.body, {
        subtree: true,
        childList: true,
        attributes: true,
        attributeFilter: [ 'style', 'class' ],
    } );
} )();
