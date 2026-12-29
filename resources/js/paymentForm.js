// The form is only passed for control panel payments. The checkout page is searched for the fields otherwise.
var authorizeForm = null;
var eraseCardData = false;

function authorizeField(selector) {
    return (authorizeForm || document).querySelector(selector);
}

function sendPaymentDataToAnet(eraseData, form) {
    eraseCardData = eraseData === true;
    authorizeForm = form || null;

    var keys = authorizeField('[id$="authorizeKeys"]');

    authorizeField('[id$="authorizeSubmit"]').disabled = true;

    // Pass the card number and expiration date to Accept.js for submission to Authorize.Net.
    Accept.dispatchData({
        // The Authorize.Net Client Key is used in place of the traditional Transaction Key. The Transaction Key
        // is a shared secret and must never be exposed. The Client Key is a public key suitable for use where
        // someone outside the merchant might see it.
        authData: {
            clientKey: keys.getAttribute('data-clientkey'),
            apiLoginID: keys.getAttribute('data-apiLoginId')
        },
        cardData: {
            cardNumber: authorizeField('[id$="number"]').value.replace(/\s+/g, ''),
            month: authorizeField('[id$="month"]').value,
            year: authorizeField('[id$="year"]').value,
            cardCode: authorizeField('[id$="cvv"]').value.replace(/\s+/g, '')
        }
    }, responseHandler);
}

function responseHandler(response) {
    // Accept.js hides the errors that are thrown here, so they're logged for the developer to see.
    try {
        if (response.messages.resultCode === "Error") {
            for (var i = 0; i < response.messages.message.length; i++) {
                console.log(response.messages.message[i].code + ": " + response.messages.message[i].text);
            }
            alert("Please check your credit card and try again.");
            authorizeField('[id$="authorizeSubmit"]').disabled = false;
        } else {
            paymentFormUpdate(response.opaqueData);
        }
    } catch (error) {
        console.error(error);
        alert("Something went wrong while processing your card. Please try again.");

        var submitButton = authorizeField('[id$="authorizeSubmit"]');
        if (submitButton) { submitButton.disabled = false; }
    }
}

function paymentFormUpdate(opaqueData) {
    authorizeField('[id$="token"]').value = opaqueData.dataValue;
    authorizeField('[id$="tokenDescriptor"]').value = opaqueData.dataDescriptor;

    // Remove Card Data so that it's not sent back to the server.
    if (eraseCardData) {
        ['number', 'month', 'year', 'cvv'].forEach(function(name) {
            authorizeField('[id$="' + name + '"]').value = '';
        });
    }

    (authorizeForm || document.getElementById("paymentForm")).submit();
}
