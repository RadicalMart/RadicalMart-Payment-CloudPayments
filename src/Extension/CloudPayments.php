<?php
/*
 * @package     RadicalMart Payment CloudPayments Plugin
 * @subpackage  plg_radicalmart_payment_cloudpayments
 * @version     __DEPLOY_VERSION__
 * @author      RadicalMart Team - radicalmart.ru
 * @copyright   Copyright (c) 2026 RadicalMart. All rights reserved.
 * @license     GNU/GPL license: https://www.gnu.org/copyleft/gpl.html
 * @link        https://radicalmart.ru/
 */

namespace Joomla\Plugin\RadicalMartPayment\CloudPayments\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\RadicalMart\Site\Model\PaymentModel as RadicalMartPaymentModel;
use Joomla\Component\RadicalMartExpress\Site\Model\PaymentModel as RadicalMartExpressPaymentModel;
use Joomla\Event\SubscriberInterface;
use Joomla\Http\HttpFactory;
use Joomla\Http\Response;
use Joomla\Plugin\RadicalMartPayment\CloudPayments\Helper\IntegrationHelper;
use Joomla\Registry\Registry;

class CloudPayments extends CMSPlugin implements SubscriberInterface
{
	/**
	 * Extension name.
	 *
	 * @var string
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public string $extension = 'plg_radicalmart_payment_cloudpayments';

	/**
	 * Load the plugin language.
	 *
	 * @var bool
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected $autoloadLanguage = true;

	/**
	 * Register current RadicalMart and RadicalMart Express payment events.
	 *
	 * @return array Subscribed event names and their handler methods.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onRadicalMartPrepareMethodForm'      => 'onRadicalMartPrepareMethodForm',
			'onRadicalMartGetOrderPaymentMethods' => 'onGetOrderPaymentMethods',
			'onRadicalMartGetOrderLogs'           => 'onGetOrderLogs',
			'onRadicalMartCheckOrderPay'          => 'onCheckOrderPay',
			'onRadicalMartPaymentPay'             => 'onPaymentPay',
			'onRadicalMartPaymentCallback'        => 'onPaymentCallback',

			'onRadicalMartExpressGetOrderPaymentMethods' => 'onGetOrderPaymentMethods',
			'onRadicalMartExpressGetOrderLogs'           => 'onGetOrderLogs',
			'onRadicalMartExpressCheckOrderPay'          => 'onCheckOrderPay',
			'onRadicalMartExpressPaymentPay'             => 'onPaymentPay',
			'onRadicalMartExpressPaymentCallback'        => 'onPaymentCallback'
		];
	}


	/**
	 * Prepare method form plugin.
	 *
	 * @param   Form      $form     A Form object being modified.
	 * @param   mixed     $data     The original data for the form.
	 * @param   Registry  $tmpData  Additional data from method/plugin.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public function onRadicalMartPrepareMethodForm(Form $form, mixed $data, mixed $tmpData)
	{
		$component = IntegrationHelper::RadicalMart;

		$ParamsHelper = IntegrationHelper::getParamsHelper($component);
		$params       = $ParamsHelper::getComponentParams();
		$root         = Uri::getInstance()->toString(['scheme', 'host', 'port']);
		$entry        = $root . '/' . $params->get('payment_entry', 'radicalmart_payment') . '/callback';
		$form->setFieldAttribute('callback_url', 'default', $entry, 'params');

		$PriceHelper = IntegrationHelper::getPriceHelper($component);
		$currencies  = $PriceHelper::getCurrencies();

		$xml = new \SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><form/>');
		$xml->addAttribute('addfieldprefix', 'Joomla\Component\RadicalMart\Administrator\Field');
		$fieldset = $xml->addChild('fieldset');
		$fieldset->addAttribute('name', 'settings_currency');

		$fields = $fieldset->addChild('fields');
		$fields->addAttribute('name', 'params');
		foreach ($currencies as $currency)
		{
			if ($currency['code'] === 'RUB')
			{
				continue;
			}

			$field = $fields->addChild('field');
			$field->addAttribute('name', 'convert_rate_' . $currency['code']);
			$field->addAttribute('type', 'price');
			$field->addAttribute('label', '1 ' . $currency['code'] . ' = ');
			$field->addAttribute('currency', 'RUB');
		}

		$form->load($xml);
	}

	/**
	 * Prepare payment method data exposed to the order.
	 *
	 * @param   string  $context   Context selector string.
	 * @param   object  $method    Payment method data.
	 * @param   array   $formData  Order form data.
	 * @param   array   $products  Order products data.
	 * @param   array   $currency  Order currency data.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public function onGetOrderPaymentMethods(string $context, object $method, array $formData,
	                                         array  $products, array $currency): void
	{
		if (!IntegrationHelper::getComponentFromContext($context))
		{
			$method->disabled = true;

			return;
		}

		$method->params = clone $method->params;
		foreach (['public_id', 'api_secret', 'inn'] as $name)
		{
			$method->params->set($name, '');
		}

		$method->order              = new \stdClass();
		$method->order->id          = $method->id;
		$method->order->title       = $method->title;
		$method->order->code        = $method->code;
		$method->order->description = $method->description;
		$method->order->price       = [];
	}

	/**
	 * Translate current and historical CloudPayments order logs.
	 *
	 * @param   string  $context  Context selector string.
	 * @param   array   $log      Order log data to prepare for display.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public function onGetOrderLogs(string $context, array &$log): void
	{
		if (!str_starts_with($log['action'], 'cloudpayments_'))
		{
			return;
		}

		$event              = substr($log['action'], strlen('cloudpayments_'));
		$log['action_text'] = Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_LOGS_' . strtoupper($event));
		if ($event === 'paid')
		{
			$log['message'] = Text::sprintf('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_LOGS_PAID_MESSAGE',
				htmlspecialchars((string) ($log['transaction_id'] ?? ''), ENT_QUOTES, 'UTF-8'));
		}
		elseif ($event === 'pay_success')
		{
			$log['message'] = Text::sprintf('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_LOGS_PAY_SUCCESS_MESSAGE',
				htmlspecialchars((string) ($log['invoice_id'] ?? ''), ENT_QUOTES, 'UTF-8'));
		}
		elseif ($event === 'pay_error' || $event === 'callback_error')
		{
			$log['message'] = htmlspecialchars((string) ($log['error_message'] ?? ''), ENT_QUOTES, 'UTF-8');
		}
	}

	/**
	 * Check the payment method credentials and available order statuses.
	 *
	 * @param   string  $context  Context selector string.
	 * @param   object  $order    Order data.
	 *
	 * @throws \Exception
	 *
	 * @return bool True if the order can be paid with this method.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public function onCheckOrderPay(string $context, object $order): bool
	{
		$component = IntegrationHelper::getComponentFromContext($context);
		if (!$component || !$this->checkOrderPaymentPlugin($order))
		{
			return false;
		}

		$params = $this->getPaymentMethodParams($component, (int) $order->payment->id);

		return $params->get('public_id') !== '' && $params->get('api_secret') !== ''
			&& in_array((int) $order->status->id, array_map('intval', $params->get('statuses_available', [])), true);
	}

	/**
	 * Create an invoice and return its hosted payment URL.
	 *
	 * @param   string    $context  Context selector string.
	 * @param   object    $order    Order data.
	 * @param   array     $links    Payment flow URLs.
	 * @param   Registry  $params   Component parameters.
	 *
	 * @throws \Exception
	 *
	 * @return array Payment redirect data.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public function onPaymentPay(string $context, object $order, array $links, Registry $params): array
	{
		$component    = IntegrationHelper::getComponentFromContext($context);
		$debug        = ($component) ? IntegrationHelper::getDebugHelper($component) : false;
		$debugger     = 'payment.pay';
		$debuggerFile = 'site_payment_controller.php';
		$debugAction  = 'Check component';
		$debugData    = [
			'context'           => $context,
			'order_id'          => $order->id,
			'order_number'      => $order->number,
			'payment_method_id' => (isset($order->payment->id)) ? $order->payment->id : null
		];

		try
		{
			if (!$component)
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INCORRECT_COMPONENT'));
			}
			$debugAction = 'Check payment method';
			if (!$this->checkOrderPaymentPlugin($order))
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INCORRECT_PLUGIN'));
			}
			$debugAction = 'Check payment availability';
			if (!$this->onCheckOrderPay($context, $order))
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_PAYMENT_NOT_AVAILABLE'));
			}

			$debugAction = 'Get payment method params';
			$params      = $this->getPaymentMethodParams($component, (int) $order->payment->id);

			$debugAction               = 'Prepare api request data';
			$request                   = $this->getPayRequest($component, $order, $links, $params);
			$debugData['amount']       = $request['data']['Amount'];
			$debugData['currency']     = $request['data']['Currency'];
			$debugData['request_url']  = $request['url'];
			$debugData['request_data'] = $request['data'];
			$debug::addDebug($debugger, $debuggerFile, $debugAction = 'Create CloudPayments invoice', 'start',
				null, $debugData);

			$response                   = $this->sendPostRequest($request['url'], $request['data'], $request['headers']);
			$debugData['response_data'] = $response->toArray();
			$debug::addDebug($debugger, $debuggerFile, $debugAction, 'success', null, $debugData);

			$debugAction = 'Check invoice data';
			$invoice     = $response->get('Model');
			if (empty($invoice->Url) || empty($invoice->Id))
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INVALID_RESPONSE'));
			}

			$debugAction             = 'Add order log';
			$debugData['invoice_id'] = $invoice->Id;
			IntegrationHelper::addOrderLog($component, (int) $order->id, 'cloudpayments_pay_success', [
				'plugin'     => $this->_name,
				'group'      => $this->_type,
				'invoice_id' => $invoice->Id
			]);
			$debug::addDebug($debugger, $debuggerFile, $debugAction, 'success',
				null, ['invoice_id' => $invoice->Id]);

			return ['pay_instant' => true, 'link' => $invoice->Url];
		}
		catch (\Throwable $e)
		{
			$debugData['action']        = $debugAction;
			$debugData['error_code']    = $e->getCode();
			$debugData['error_message'] = $e->getMessage();

			IntegrationHelper::addLog($this->extension . '.pay.error', Log::ERROR,
				$e->getMessage(), $debugData, (int) $e->getCode());
			if ($debug)
			{
				$debug::addDebug($debugger, $debuggerFile, $debugAction, 'error', $e->getMessage(), $debugData);
			}
			if ($component && $this->checkOrderPaymentPlugin($order))
			{
				IntegrationHelper::addOrderLog($component, (int) $order->id, 'cloudpayments_pay_error', [
					'plugin'        => $this->_name,
					'group'         => $this->_type,
					'error_message' => $e->getMessage()
				]);
			}

			throw new \Exception('CloudPayments: ' . $e->getMessage(), (int) $e->getCode(), $e);
		}
	}

	/**
	 * Verify the callback and register only a completed payment returned by the gateway API.
	 *
	 * @param   string                                                  $context  Context selector string.
	 * @param   array                                                   $input    Callback data.
	 * @param   RadicalMartPaymentModel|RadicalMartExpressPaymentModel  $model    Component payment model.
	 * @param   Registry                                                $params   Component parameters.
	 *
	 * @throws \Exception
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public function onPaymentCallback(string                                                 $context, array $input,
	                                  RadicalMartPaymentModel|RadicalMartExpressPaymentModel $model, Registry $params): void
	{
		$component    = IntegrationHelper::getComponentFromContext($context);
		$order        = false;
		$signed       = false;
		$debug        = ($component) ? IntegrationHelper::getDebugHelper($component) : false;
		$debugger     = 'payment.callback';
		$debuggerFile = 'site_payment_controller.php';
		$debugAction  = 'Check component';
		$debugData    = [
			'context'        => $context,
			'order_id'       => null,
			'transaction_id' => (isset($input['TransactionId'])) ? $input['TransactionId'] : null,
			'input'          => array_intersect_key($input, array_flip([
				'TransactionId', 'InvoiceId', 'Status', 'OperationType', 'Amount', 'Currency',
				'PaymentAmount', 'PaymentCurrency', 'TestMode'
			]))
		];

		try
		{
			if (!$component)
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INCORRECT_COMPONENT'));
			}
			$debug::addDebug($debugger, $debuggerFile, $debugAction = 'Check input data', 'start',
				null, $debugData, null, false);
			if (empty($input['TransactionId']))
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_TRANSACTION_NOT_FOUND'));
			}
			$debugAction = 'Get order';
			if (empty($input['InvoiceId']) || !$order = $model->getOrder($input['InvoiceId']))
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_ORDER_NOT_FOUND'));
			}
			$debugData['order_id']          = $order->id;
			$debugData['order_number']      = $order->number;
			$debugData['payment_method_id'] = (isset($order->payment->id)) ? $order->payment->id : null;
			$debugData['order_status_id']   = (isset($order->status->id)) ? $order->status->id : null;
			$debugAction                    = 'Check payment method';
			if (!$this->checkOrderPaymentPlugin($order))
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INCORRECT_PLUGIN'));
			}

			$debugAction                 = 'Get payment method params';
			$params                      = $this->getPaymentMethodParams($component, (int) $order->payment->id);
			$debugData['paid_status_id'] = (int) $params->get('statuses_paid');

			$debugAction = 'Check signature';
			$this->checkSignature($params);
			$signed                       = true;
			$debugData['signature_valid'] = true;

			$debugAction = 'Prepare api request data';
			if (!$params->get('public_id') || !$params->get('api_secret'))
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INCORRECT_API_ACCESS'));
			}

			$url     = 'https://api.cloudpayments.ru/payments/get';
			$data    = ['TransactionId' => $input['TransactionId']];
			$headers = [
				'Accept'        => 'application/json',
				'Authorization' => 'Basic ' . base64_encode($params->get('public_id') . ':' . $params->get('api_secret'))
			];

			$debugData['request_url']  = $url;
			$debugData['request_data'] = $data;
			$debug::addDebug($debugger, $debuggerFile, $debugAction = 'Send validate api request', 'start',
				null, $debugData);
			$response                   = $this->sendPostRequest($url, $data, $headers);
			$debugData['response_data'] = $response->toArray();
			$debug::addDebug($debugger, $debuggerFile, $debugAction, 'success', null, $debugData);

			$debugAction                     = 'Check transaction data';
			$transaction                     = $response->get('Model');
			$transactionId                   = (isset($transaction->TransactionId)) ? (string) $transaction->TransactionId : '';
			$invoiceId                       = (isset($transaction->InvoiceId)) ? (string) $transaction->InvoiceId : '';
			$debugData['transaction_status'] = (isset($transaction->Status)) ? $transaction->Status : null;
			if ($transactionId !== (string) $input['TransactionId'] || $invoiceId !== (string) $order->number)
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_TRANSACTION_MISMATCH'));
			}

			if ($transaction->Status !== 'Completed')
			{
				$debug::addDebug($debugger, $debuggerFile, $debugAction, 'response', null, $debugData);
				$this->setCallbackResponse();

				return;
			}

			$addLog = true;
			foreach ($order->logs as $log)
			{
				$logTransactionId = (isset($log['transaction_id'])) ? (string) $log['transaction_id'] : '';
				if ($log['action'] === 'cloudpayments_paid' && $logTransactionId === $transactionId)
				{
					$addLog = false;

					break;
				}
			}

			$debugAction = 'Check paid status';
			$paid        = (int) $params->get('statuses_paid');
			if (!$paid)
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_PAID_STATUS'));
			}
			$debugAction = 'Change order status';
			if ((int) $order->status->id !== $paid && !$model->updateStatus((int) $order->id, $paid, false, -1))
			{
				$debugData['model_errors'] = [];
				foreach ($model->getErrors() as $error)
				{
					$debugData['model_errors'][] = ($error instanceof \Exception) ? $error->getMessage() : $error;
				}

				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_STATUS_UPDATE'));
			}
			if ($addLog)
			{
				$debugAction = 'Add order log';
				$model->addLog((int) $order->id, 'cloudpayments_paid', [
					'plugin'         => $this->_name,
					'group'          => $this->_type,
					'transaction_id' => $transaction->TransactionId,
					'user_id'        => -1
				]);
			}

			$debug::addDebug($debugger, $debuggerFile, 'Register CloudPayments payment',
				'success', null, ['order_id' => $order->id, 'transaction_id' => $transaction->TransactionId]);
			$this->setCallbackResponse();
		}
		catch (\Throwable $e)
		{
			$debugData['action']        = $debugAction;
			$debugData['error_code']    = $e->getCode();
			$debugData['error_message'] = $e->getMessage();

			IntegrationHelper::addLog($this->extension . '.callback.error', Log::ERROR,
				$e->getMessage(), $debugData, (int) $e->getCode());
			if ($debug)
			{
				$debug::addDebug($debugger, $debuggerFile, $debugAction, 'error', $e->getMessage(), $debugData);
			}
			if ($signed)
			{
				$model->addLog((int) $order->id, 'cloudpayments_callback_error', [
					'plugin'        => $this->_name,
					'group'         => $this->_type,
					'error_message' => $e->getMessage(),
					'user_id'       => -1
				]);
			}

			$this->setCallbackResponse();
		}
	}

	/**
	 * Read credentials from the owning component instead of public order parameters.
	 *
	 * @param   string  $component  Component name.
	 * @param   int     $method_id  Payment method ID.
	 *
	 * @throws \Exception
	 *
	 * @return Registry Payment method parameters.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected function getPaymentMethodParams(string $component, int $method_id): Registry
	{
		$params = clone IntegrationHelper::getParamsHelper($component)::getPaymentMethodsParams($method_id);
		foreach (['public_id', 'api_secret', 'inn', 'callback_url'] as $name)
		{
			$params->set($name, trim((string) $params->get($name, '')));
		}

		if ($component === IntegrationHelper::RadicalMartExpress)
		{
			$params->set('statuses_available', [1]);
			$params->set('statuses_paid', 2);
		}

		return $params;
	}

	/**
	 * Check ownership of an order payment method.
	 *
	 * @param   object  $order  Order data.
	 *
	 * @return bool True if the order uses this payment plugin.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected function checkOrderPaymentPlugin(object $order): bool
	{
		return !empty($order->payment->id) && ($order->payment->plugin ?? '') === $this->_name;
	}

	/**
	 * Prepare the hosted invoice and optional fiscal receipt.
	 *
	 * @param   string    $component  Component name.
	 * @param   object    $order      Order data.
	 * @param   array     $links      Payment flow URLs.
	 * @param   Registry  $params     Payment method parameters.
	 *
	 * @throws \Exception
	 *
	 * @return array Request URL, data and headers for creating a CloudPayments invoice.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected function getPayRequest(string $component, object $order, array $links, Registry $params): array
	{
		if (!$params->get('public_id') || !$params->get('api_secret'))
		{
			throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INCORRECT_API_ACCESS'));
		}

		$data = [
			'Amount'             => $order->total['final'],
			'Currency'           => $order->currency['code'],
			'Description'        => $order->title,
			'InvoiceId'          => $order->number,
			'SuccessRedirectUrl' => $links['success'] . '/' . $order->number,
			'FailRedirectUrl'    => $links['error'] . '/' . $order->number
		];

		if ($this->getApplication()->getLanguage()->getTag() !== 'ru-RU')
		{
			$data['CultureName'] = 'en-US';
		}

		if (!empty($order->contacts['email']))
		{
			$data['Email']     = $order->contacts['email'];
			$data['SendEmail'] = (bool) $params->get('send_email', 1);
		}
		if (!empty($order->contacts['phone']))
		{
			$data['Phone']   = IntegrationHelper::getUserHelper($component)::cleanPhone($order->contacts['phone']);
			$data['SendSms'] = (bool) $params->get('send_sms', 1);
		}

		if (!empty($order->receipt))
		{
			$data['Amount']      = $order->receipt->amount;
			$data['Description'] = $order->receipt->order_description;
			$receipt             = $this->getReceipt($order->receipt, $params);
			if (isset($data['Email']))
			{
				$receipt['email'] = $data['Email'];
			}
			if (isset($data['Phone']))
			{
				$receipt['phone'] = $data['Phone'];
			}

			$data['JsonData'] = [
				'cloudpayments' => [
					'InvoiceId'       => $order->number,
					'Type'            => 'Income',
					'Inn'             => $params->get('inn'),
					'customerReceipt' => $receipt
				]
			];
		}

		$code = $order->currency['code'];
		if ($code !== 'RUB' && (int) $params->get('convert_to_rub', 0) === 1)
		{
			$PriceHelper = IntegrationHelper::getPriceHelper($component);

			$rate = $PriceHelper::clean($params->get('convert_rate_' . $code, 0), 'RUB');
			if (!empty($rate))
			{

				$data['Currency'] = 'RUB';
				$data['Amount']   = $PriceHelper::clean($data['Amount'] * $rate, 'RUB');

				if (!empty($data['JsonData']['cloudpayments']['customerReceipt']['items']))
				{
					$amount = 0;
					foreach ($data['JsonData']['cloudpayments']['customerReceipt']['items'] as &$item)
					{
						$item['price']  = $PriceHelper::clean($item['price'] * $rate, 'RUB');
						$item['amount'] = $PriceHelper::clean($item['price'] * $item['quantity'], 'RUB');

						$amount += $item['amount'];
					}

					$amount = $PriceHelper::clean($amount, 'RUB');

					$data['Amount']                                                                = $amount;
					$data['JsonData']['cloudpayments']['customerReceipt']['amounts']['electronic'] = $amount;
				}
			}
		}

		if (isset($data['JsonData']))
		{
			$data['JsonData'] = json_encode($data['JsonData'], JSON_UNESCAPED_UNICODE);
		}

		return [
			'url'     => 'https://api.cloudpayments.ru/orders/create',
			'data'    => $data,
			'headers' => [
				'Accept'        => 'application/json',
				'Authorization' => 'Basic ' . base64_encode($params->get('public_id') . ':' . $params->get('api_secret'))
			]
		];
	}

	/**
	 * Map the prepared Fiscalization receipt to the CloudKassir contract.
	 *
	 * @param   object    $receipt  Prepared Fiscalization receipt.
	 * @param   Registry  $params   Payment method parameters.
	 *
	 * @throws \Exception
	 *
	 * @return array CloudKassir receipt data.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected function getReceipt(object $receipt, Registry $params): array
	{
		$methods = [
			'full_prepayment' => 1,
			'prepayment'      => 2,
			'advance'         => 3,
			'full_payment'    => 4,
			'partial_payment' => 5,
			'credit'          => 6,
			'credit_payment'  => 7
		];
		$objects = [
			'commodity'             => 1,
			'excise'                => 2,
			'job'                   => 3,
			'service'               => 4,
			'gambling_bet'          => 5,
			'gambling_prize'        => 6,
			'lottery'               => 7,
			'lottery_prize'         => 8,
			'intellectual_activity' => 9,
			'payment'               => 10,
			'agent_commission'      => 11,
			'award'                 => 12,
			'another'               => 13,
			'property_right'        => 14,
			'non-operating_gain'    => 15,
			'insurance_premium'     => 16,
			'sales_tax'             => 17,
			'deposit'               => 19,
			'expense'               => 20,
			'pension_insurance'     => 21,
			'medical_insurance_ip'  => 23,
			'medical_insurance'     => 24,
			'social_insurance'      => 25,
			'casino_payment'        => 26
		];
		$vat     = [
			'none'   => null,
			'vat0'   => 0,
			'vat5'   => 5,
			'vat7'   => 7,
			'vat10'  => 10,
			'vat20'  => 20,
			'vat22'  => 22,
			'vat105' => 105,
			'vat107' => 107,
			'vat110' => 110,
			'vat120' => 120,
			'vat122' => 122
		];
		$result  = [
			'items'   => [],
			'amounts' => ['electronic' => $receipt->amount, 'advancePayment' => 0, 'credit' => 0, 'provision' => 0]
		];
		if ((int) $params->get('taxation_system', -1) !== -1)
		{
			$result['taxationSystem'] = (int) $params->get('taxation_system');
		}
		if ($params->get('calculation_place'))
		{
			$result['calculationPlace'] = $params->get('calculation_place');
		}

		foreach ($receipt->items as $item)
		{
			if (!isset($methods[$item['payment_method']], $objects[$item['payment_object']])
				|| !array_key_exists($item['vat']['type'], $vat))
			{
				throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_FISCALIZATION_VALUE'));
			}

			$result['items'][] = [
				'label'           => $item['name'],
				'price'           => $item['price_discount'],
				'quantity'        => $item['quantity'],
				'amount'          => $item['sum'],
				'vat'             => $vat[$item['vat']['type']],
				'method'          => $methods[$item['payment_method']],
				'object'          => $objects[$item['payment_object']],
				'measurementUnit' => $item['measurement_unit']
			];
		}

		return $result;
	}

	/**
	 * Method to send a POST request.
	 *
	 * @param   string  $url      Request URL.
	 * @param   array   $data     Request data.
	 * @param   array   $headers  Request headers.
	 *
	 * @throws \Exception
	 *
	 * @return Registry Parsed CloudPayments response data.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected function sendPostRequest(string $url, array $data, array $headers = []): Registry
	{
		if (!isset($headers['Content-Type']))
		{
			$headers['Content-Type'] = 'application/json';
		}

		$data = json_encode($data, JSON_UNESCAPED_UNICODE);

		// Send request
		$http = (new HttpFactory)->getHttp(
			['transport.curl' =>
				 [
					 CURLOPT_SSL_VERIFYHOST => 0,
					 CURLOPT_SSL_VERIFYPEER => 0
				 ]
			]
		);

		return $this->parseResponse($http->post($url, $data, $headers));
	}

	/**
	 * Method to parse a CloudPayments API response.
	 *
	 * @param   Response  $response  HTTP response received from CloudPayments.
	 *
	 * @throws \Exception
	 *
	 * @return Registry Parsed CloudPayments response data.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected function parseResponse(Response $response): Registry
	{
		$code     = $response->getStatusCode();
		$message  = $response->getReasonPhrase();
		$contents = (string) $response->getBody();
		$details  = 'HTTP: ' . $code . PHP_EOL
			. 'Content-Type: ' . $response->getHeaderLine('Content-Type') . PHP_EOL
			. 'Response: ' . $contents;

		if ($code !== 200)
		{
			throw new \Exception(Text::sprintf('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_HTTP',
					$code, $message) . PHP_EOL . $details, $code);
		}

		if (empty($contents) || !str_starts_with($contents, '{'))
		{
			throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INVALID_RESPONSE')
				. PHP_EOL . $details, $code);
		}

		try
		{
			$registry = new Registry($contents);
		}
		catch (\Throwable $e)
		{
			throw new \Exception($e->getMessage() . PHP_EOL . $details, $code, $e);
		}

		if (!$registry->get('Success'))
		{
			$message = $registry->get('Message');
			if (empty($message))
			{
				$message = Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INVALID_RESPONSE');
			}

			throw new \Exception($message . PHP_EOL . $details, $code);
		}

		return $registry;
	}

	/**
	 * Check the original POST body or GET query against the documented HMAC headers.
	 *
	 * @param   Registry  $params  Payment method parameters.
	 *
	 * @throws \Exception
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected function checkSignature(Registry $params): void
	{
		$input   = $this->getApplication()->getInput();
		$content = $input->server->get('HTTP_CONTENT_HMAC', '', 'raw');
		$decoded = $input->server->get('HTTP_X_CONTENT_HMAC', '', 'raw');
		$message = ($input->getMethod() === 'GET')
			? $input->server->get('QUERY_STRING', '', 'raw') : file_get_contents('php://input');

		if (!is_string($message) || ($content === '' && $decoded === ''))
		{
			throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INCORRECT_SIGNATURE'));
		}

		$secret = $params->get('api_secret');
		if ($content !== '' && hash_equals(base64_encode(hash_hmac('sha256', $message, $secret, true)), $content))
		{
			return;
		}
		if ($decoded !== '' && hash_equals(base64_encode(hash_hmac('sha256', urldecode($message), $secret, true)), $decoded))
		{
			return;
		}

		throw new \Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_INCORRECT_SIGNATURE'));
	}

	/**
	 * Method to set the CloudPayments callback response.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected function setCallbackResponse(): void
	{
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['code' => 0]);
		$this->getApplication()->close();
	}
}
