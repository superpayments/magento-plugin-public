/*browser:true*/
/*global define*/
define(
    [
        'jquery',
        'Magento_Checkout/js/view/payment/default',
        'mage/url',
        'Magento_Checkout/js/action/redirect-on-success',
        'Magento_Checkout/js/model/quote',
        'Magento_Checkout/js/model/full-screen-loader',
        'mage/translate',
        'Magento_Customer/js/customer-data',
    ],
    function (
        $,
        Component,
        url,
        redirectOnSuccess,
        quote,
        fullScreenLoader,
        $t,
        customerData,
    ) {
        'use strict';

        var mode = window.checkoutConfig.payment.super_payment_gateway.mode;
        var debug = window.checkoutConfig.payment.super_payment_gateway.debug;
        var paymentLogo = window.checkoutConfig.payment.super_payment_gateway.paymentLogo;
        var isDefault = window.checkoutConfig.payment.super_payment_gateway.isDefault;
        var loaderContainerId = window.checkoutConfig.payment.super_payment_gateway.loaderContainerId;
        var loaded = false;

        return Component.extend({
            defaults: {
                template: 'Superpayments_SuperPayment/payment/form',
                redirectAfterPlaceOrder: true
            },

            initialize: function () {
                loaded = false;
                this.walletHandlerRegistrationInterval = null;
                this.walletHandlerRegistered = false;
                this.walletCheckoutApi = null;
                this.walletOrderInProgress = false;
                return this._super();
            },

            initObservable: function () {

                this._super()
                    .observe([
                        'canPlaceOrder'
                    ]);

                if (isDefault) {
                    this.selectPaymentMethod();
                }

                quote.totals.subscribe(function (totals)
                {
                    if (!totals || !totals.grand_total) {
                        return;
                    }

                    var minorUnitAmount = Math.round(totals.grand_total*100);
                    if (totals.quote_currency_code === totals.base_currency_code && totals.grand_total !== totals.base_grand_total) {
                        //fix for magento versions prior 2.4.6
                        minorUnitAmount = Math.round(totals.base_grand_total*100);
                    }

                    $('super-payment-method-title').attr('cartAmount', minorUnitAmount);
                    $('super-checkout').attr('amount', minorUnitAmount);
                    $('super-payment-method-description').attr('cartAmount', minorUnitAmount);
                }, this);

                quote.billingAddress.subscribe(function (billingAddress)
                {
                    if (!billingAddress)
                        return;

                    if (!billingAddress.telephone)
                        return;

                    this.insertMemberNumber(billingAddress.telephone);
                }, this);

                quote.shippingAddress.subscribe(function (shippingAddress)
                {
                    if (!shippingAddress)
                        return;

                    if (!shippingAddress.telephone)
                        return;

                    this.insertMemberNumber(shippingAddress.telephone);
                }, this);

                return this;
            },

            getCode: function() {
                return 'super_payment_gateway';
            },

            getData: function() {
                return {
                    'method': this.item.method,
                    'additional_data': {
                    }
                };
            },

            getLogo: function(){
                return paymentLogo;
            },

            getSuperDiscountBanner(){
                var offerurl =  url.build('superpayment/discount/offerbanner');
                if(loaded) return;
                var self = this;
                $.ajax({
                    url: offerurl,
                    dataType : 'json',
                    type : 'POST',
                    async: false,
                    cache: false,
                    beforeSend: function() {
                        $(loaderContainerId).trigger('processStart');
                    },
                    success: function(data, status, xhr) {
                        $(loaderContainerId).trigger('processStop');
                        $(".superpaymentmethod").show();
                        var description = data.description;
                        var title = data.title;
                        $(".superblockcontent").html(description);
                        $(".superpayment_title").html(title);
                        self.insertMemberNumber();
                        self.registerWalletsHandler();
                    },
                    error: function (xhr, status, errorThrown) {
                        console.log('Error happens. Try again.');
                        console.log(errorThrown);
                        $(loaderContainerId).trigger('processStop');
                    }
                });
                loaded = true;
            },

            registerWalletsHandler: function() {
                var self = this;
                var registrationAttempts = 0;
                var maxRegistrationAttempts = 40;

                this.unregisterWalletsHandler();

                this.walletHandlerRegistrationInterval = setInterval(function () {
                    var checkoutElement = document.querySelector('super-checkout');
                    var checkoutApi;
                    var registerWalletHandler;

                    registrationAttempts++;

                    if (checkoutElement) {
                        // Keep the opt-in on the active component as well as the HTML
                        // returned by the controller.
                        checkoutElement.setAttribute('support-express-wallets', 'true');
                    }

                    checkoutApi = checkoutElement &&
                        (typeof checkoutElement.registerWalletsHandler === 'function' ||
                            typeof checkoutElement.registerWalletPaymentHandler === 'function') ?
                        checkoutElement : window.superCheckout;

                    registerWalletHandler = checkoutApi &&
                        (checkoutApi.registerWalletsHandler || checkoutApi.registerWalletPaymentHandler);

                    if (typeof registerWalletHandler !== 'function') {
                        if (registrationAttempts >= maxRegistrationAttempts) {
                            clearInterval(self.walletHandlerRegistrationInterval);
                            self.walletHandlerRegistrationInterval = null;
                            console.error('SuperPayments wallet handler could not be registered.');
                        }
                        return;
                    }

                    clearInterval(self.walletHandlerRegistrationInterval);
                    self.walletHandlerRegistrationInterval = null;

                    registerWalletHandler.call(checkoutApi, function () {
                        if (self.isProcessing) {
                            return false;
                        }

                        self.isProcessing = true;
                        fullScreenLoader.startLoader();

                        self.walletOrderInProgress = true;
                        try {
                            // The wallet is already tokenised; do not submit it again.
                            var orderPlaced = self.placeOrder();
                            if (!orderPlaced) {
                                self.walletOrderInProgress = false;
                                self.handleSuperErrorResponse();
                            }
                            return orderPlaced;
                        } catch (error) {
                            self.walletOrderInProgress = false;
                            self.handleSuperErrorResponse();
                            console.error('SuperPayments wallet order error:', error);
                            self.messageContainer.addErrorMessage({
                                message: $t('An error occurred while placing your order. Please try again.')
                            });
                            self.showWalletError();
                            return false;
                        }
                    });

                    self.walletCheckoutApi = checkoutApi;
                    self.walletHandlerRegistered = true;

                    if (debug) {
                        console.info('SuperPayments express wallet handler registered.');
                    }
                }, 500);
            },

            unregisterWalletsHandler: function() {
                if (this.walletHandlerRegistrationInterval) {
                    clearInterval(this.walletHandlerRegistrationInterval);
                    this.walletHandlerRegistrationInterval = null;
                }

                if (this.walletHandlerRegistered && this.walletCheckoutApi) {
                    if (typeof this.walletCheckoutApi.unregisterWalletHandler === 'function') {
                        this.walletCheckoutApi.unregisterWalletHandler();
                    } else if (typeof this.walletCheckoutApi.unregisterWalletPaymentHandler === 'function') {
                        this.walletCheckoutApi.unregisterWalletPaymentHandler();
                    }
                }

                this.walletHandlerRegistered = false;
                this.walletCheckoutApi = null;
            },

            dispose: function () {
                this.unregisterWalletsHandler();
                return this._super();
            },

            afterPlaceOrder: function() {
                redirectOnSuccess.redirectUrl = url.build('superpayment/payment/redirect');
                this.redirectAfterPlaceOrder = true;
            },

            getPlaceOrderDeferredObject: function() {
                var self = this;
                var deferred = this._super();

                if (this.walletOrderInProgress) {
                    deferred.done(function () {
                        self.walletOrderInProgress = false;
                        fullScreenLoader.stopLoader();
                    });
                    deferred.fail(function () {
                        self.walletOrderInProgress = false;
                        self.handleSuperErrorResponse();
                        self.showWalletError();
                    });
                }

                return deferred;
            },

            showWalletError: function() {
                var paymentInput = document.getElementById(this.getCode());
                var paymentMethod = paymentInput && paymentInput.closest('.payment-method');
                var message = paymentMethod && paymentMethod.querySelector('[data-role="checkout-messages"] .message-error');

                if (message) {
                    message.scrollIntoView({block: 'center'});
                }
            },

            handleSuperErrorResponse: function() {
                this.isProcessing = false;
                fullScreenLoader.stopLoader();
            },

            insertMemberNumber: function(phoneNumber = null) {
                try {
                    if (window.superCheckout && $('super-checkout').length > 0 && $('super-checkout').attr('phone-number') === '') {
                        var billingPhone = phoneNumber !== null ? phoneNumber : (quote.billingAddress() ? quote.billingAddress().telephone : '');
                        if (billingPhone && billingPhone.length >= 10) {
                            $('super-checkout').attr('phone-number', billingPhone);
                        }
                    }
                } catch (error) {
                    console.error('Super insert member number error occurred:', error);
                }
            },

            placeOrderClick: function (data, event) {
                var self = this;

                try {
                    if (this.isProcessing) {
                        return false;
                    } else {
                        this.isProcessing = true;
                    }

                    fullScreenLoader.startLoader();

                    if (!window.superCheckout) {
                        self.messageContainer.addErrorMessage({message: 'Please wait for the payment form to load, then try again.'});
                        throw new Error('window.superCheckout is not yet available');
                    }

                    const {
                        cusFirstName,
                        cusLastName,
                        cusEmail,
                        cusPhoneNumber
                    } = this.getCustomerDetails();

                    window.superCheckout.submit({
                        customerInformation: {
                            firstName:   cusFirstName,
                            lastName:    cusLastName,
                            email:       cusEmail,
                            phoneNumber: cusPhoneNumber,
                        }
                    }).then(function (response) {
                        if (response.status === 'SUCCESS') {
                            self.placeOrder();
                        } else if (response.status === 'FAILURE') {
                            self.messageContainer.addErrorMessage({message: $t(response.errorMessage)});
                        }

                        if (response.status !== 'PENDING') {
                            self.handleSuperErrorResponse();
                        }
                    }).catch(function (err) {
                        console.log(err);
                        self.messageContainer.addErrorMessage({message: 'An error occurred on the server. Please try again, if the problem persists please contact us. (' + err + ')'});
                        self.handleSuperErrorResponse();
                    });

                } catch (error) {
                    console.error('Super place order error occurred:', error);
                    self.handleSuperErrorResponse();
                }

                return false;
            },

            getCustomerDetails: function() {
                try {
                    const billing = quote.billingAddress() || {};
                    const {
                        telephone:   cusPhoneNumber = '',
                        firstname:   cusFirstName   = '',
                        lastname:    cusLastName    = ''
                    } = billing;

                    const customer = customerData?.get('customer')() || {};
                    let spContact = '';
                    if (customer.spContact) {
                        try {
                            spContact = atob(customer.spContact);
                        } catch (e) {
                            console.warn('SuperPayments failed to decode sp contact:', e);
                        }
                    }
                    const cusEmail = spContact || quote.guestEmail || '';

                    return { cusFirstName, cusLastName, cusEmail, cusPhoneNumber };
                } catch (error) {
                    console.error('SuperPayments error retrieving customer details:', error);
                    return { cusFirstName: '', cusLastName: '', cusEmail: '', cusPhoneNumber: '' };
                }
            },

        });
    }
);
