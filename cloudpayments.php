<?php
/*
 * @package     RadicalMart Package
 * @subpackage  plg_radicalmart_payment_cloudpayments
 * @version     __DEPLOY_VERSION__
 * @author      Delo Design - delo-design.ru
 * @copyright   Copyright (c) 2021 Delo Design. All rights reserved.
 * @license     GNU/GPL license: https://www.gnu.org/copyleft/gpl.html
 * @link        https://delo-design.ru/
 */

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\Http;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

class plgRadicalMart_PaymentCloudPayments extends CMSPlugin
{
	/**
	 * Loads the application object.
	 *
	 * @var  CMSApplication
	 *
	 * @since   1.0.0
	 */
	protected $app = null;

	/**
	 * Loads the database object.
	 *
	 * @var  JDatabaseDriver
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	protected $db = null;

	/**
	 * Affects constructor behavior.
	 *
	 * @var  boolean
	 *
	 * @since   1.0.0
	 */
	protected $autoloadLanguage = true;

	/**
	 * Payment method params.
	 *
	 * @var  Registry
	 *
	 * @since   __DEPLOY_VERSION__
	 */
	protected $_paymentMethodParams = null;

	/**
	 * Method to send data for Express config.
	 *
	 * @return array Express list data.
	 *
	 * @since   1.0.0
	 */
	public function onRadicalMartExpressPaymentMethods()
	{
		return array(
			'text'  => Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_EXPRESS_TITLE'),
			'value' => 'cloudpayments'
		);
	}

	/**
	 * Prepare order shipping method data.
	 *
	 * @param   string  $context   Context selector string.
	 * @param   object  $method    Method data.
	 * @param   array   $formData  Order form data.
	 * @param   array   $products  Order products data.
	 * @param   array   $currency  Order currency data.
	 *
	 * @throws  Exception
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function onRadicalMartGetPaymentMethods($context, $method, $formData, $products, $currency)
	{
		// Set disabled
		$method->disabled = false;

		// Clean secret param
		$method->params->set('public_id', '');
		$method->params->set('api_secret', '');
		$method->params->set('inn', '');

		// Set order
		$method->order              = new stdClass();
		$method->order->id          = $method->id;
		$method->order->title       = $method->title;
		$method->order->code        = $method->code;
		$method->order->description = $method->description;
		$method->order->price       = array();
	}

	/**
	 * Check can order pay.
	 *
	 * @param   string  $context  Context selector string.
	 * @param   object  $order    Order Item data.
	 *
	 * @throws  Exception
	 *
	 * @return boolean True if can pay, False if not.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function onRadicalMartCheckOrderPay($context, $order)
	{
		// Check order payment method
		if (empty($order->payment)
			|| empty($order->payment->id)
			|| empty($order->payment->plugin)
			|| $order->payment->plugin !== 'cloudpayments') return false;

		// Check method params
		$params = $this->getPaymentMethodParams($order->payment->id);
		if (empty($params->get('public_id')) || empty($params->get('api_secret'))) return false;

		// Check order status
		if (empty($order->status->id) || !in_array($order->status->id, $params->get('payment_available', array())))
		{
			return false;
		}

		return true;
	}

	/**
	 * Method to get payment method params.
	 *
	 * @param   int  $pk  Payment method id.
	 *
	 * @return Registry Payment method params
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	protected function getPaymentMethodParams($pk = null)
	{
		$pk = (int) $pk;
		if (empty($pk)) return new Registry();

		if ($this->_paymentMethodParams === null) $this->_paymentMethodParams = array();
		if (!isset($this->_paymentMethodParams[$pk]))
		{
			$db                              = $this->db;
			$query                           = $db->getQuery(true)
				->select('params')
				->from($db->quoteName('#__radicalmart_payment_methods'))
				->where('id = ' . $pk);
			$this->_paymentMethodParams[$pk] = ($result = $db->setQuery($query, 0, 1)->loadResult())
				? new Registry($result) : new Registry();
		}

		return $this->_paymentMethodParams[$pk];
	}

	/**
	 * Method to create order in RadicalMart.
	 *
	 * @param   object    $order   Order data object.
	 * @param   Registry  $params  RadicalMart component params.
	 * @param   array     $links   RadicalMart plugin links.
	 *
	 * @throws  Exception
	 *
	 * @return  array  Payment redirect data on success.
	 *
	 * @since   __DEPLOY_VERSION__
	 */
	public function onRadicalMartPay($order, $links, $params)
	{
		$result = array(
			'pay_instant' => true,
			'link'        => false,
		);

		// Check order payment method
		if (empty($order->payment)
			|| empty($order->payment->id)
			|| empty($order->payment->plugin)
			|| $order->payment->plugin !== 'cloudpayments') return $result;

		// Get method params
		$params = $this->getPaymentMethodParams($order->payment->id);
		if (empty($params->get('public_id')) || empty($params->get('api_secret')))
		{
			throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_EMPTY_PAYMENTS_METHOD_PARAMS'), 500);
		}

		// Check order status
		if (empty($order->status->id) || !in_array($order->status->id, $params->get('payment_available', array())))
		{
			throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_PAYMENT_NOT_AVAILABLE'), 500);
		}

		// Prepare data
		$invoiceId       = $order->number;
		$customerReceipt = new stdClass();
		if ((int) $params->get('taxation_system', -1) !== -1)
		{
			$customerReceipt->taxationSystem = $params->get('taxation_system', 0);
		}
		if ($params->get('calculation_place'))
		{
			$customerReceipt->calculationPlace = $params->get('calculation_place');
		}

		// Prepare products
		$customerReceipt->items = array();
		foreach ($order->products as $product)
		{
			$item                  = new stdClass();
			$item->label           = $product->title;
			$item->price           = $product->order['base'];
			$item->quantity        = $product->order['quantity'];
			$item->amount          = $product->order['sum_final'];
			$item->method          = (int) $params->get('kassa_method', 0);
			$item->object          = (int) $params->get('kassa_object', 1);
			$item->measurementUnit = 'шт';
			if ((int) $params->get('cloudpayments_vat', -1) !== -1) $item->vat = $params->get('cloudpayments_vat');

			$customerReceipt->items[] = $item;
		}

		// Add shipping
		if (!empty($order->shipping) && !empty($order->shipping->order)
			&& !empty($order->shipping->order->price)
			&& (!empty($order->shipping->order->price['base']) || !empty($order->shipping->order->price['final']))
		)
		{
			$shipping              = $order->shipping;
			$item                  = new stdClass();
			$item->label           = (!empty($shipping->order->title)) ? $shipping->order->title : $shipping->title;
			$item->price           = (!empty($shipping->order->price['base'])) ? $shipping->order->price['base']
				: $shipping->order->price['final'];
			$item->quantity        = 1;
			$item->amount          = (!empty($shipping->order->price['final'])) ? $shipping->order->price['final']
				: $shipping->order->price['base'];
			$item->method          = (int) $params->get('kassa_method', 0);
			$item->object          = (int) $params->get('kassa_object', 1);
			$item->measurementUnit = 'шт';
			if ((int) $params->get('cloudpayments_vat', -1) !== -1) $item->vat = $params->get('cloudpayments_vat');

			$customerReceipt->items[] = $item;
		}

		// Prepare amounts
		$amounts                  = new stdClass();
		$amounts->electronic      = $order->total['final'];
		$amounts->advancePayment  = 0;
		$amounts->credit          = 0;
		$amounts->provision       = 0;
		$customerReceipt->amounts = $amounts;

		// Prepare data
		$data = array(
			'Amount'             => $order->total['final'],
			'Currency'           => $params->get('currency', $order->currency['code']),
			'Description'        => $order->title,
			'InvoiceId'          => $invoiceId,
			'SuccessRedirectUrl' => $links['success'] . '/' . $order->number,
			'FailRedirectUrl'    => $links['error'] . '/' . $order->number,
		);

		// Set contacts
		if (!empty($order->contacts))
		{
			if (!empty($order->contacts['email']))
			{
				$data['Email']          = $order->contacts['email'];
				$data['SendEmail']      = ($params->get('send_email', 1)) ? true : false;
				$customerReceipt->email = $order->contacts['email'];
			}

			if (!empty($order->contacts['phone']))
			{
				$phone                  = RadicalMartHelperUser::cleanPhone($order->contacts['phone']);
				$data['Phone']          = $phone;
				$data['SendSms']        = ($params->get('send_sms', 1)) ? true : false;
				$customerReceipt->phone = $phone;
			}
		}

		$cloudPayments                  = new stdClass();
		$cloudPayments->InvoiceId       = $invoiceId;
		$cloudPayments->Type            = 'Income';
		$cloudPayments->Inn             = $params->get('inn');
		$cloudPayments->customerReceipt = $customerReceipt;

		// Add recent data
		$jsonData                = new stdClass();
		$jsonData->cloudPayments = $cloudPayments;
		$data['JsonData']        = (new Registry($jsonData))->toString('json', array('bitmask' => JSON_UNESCAPED_UNICODE));

		// Create transaction request
		$request        = $this->sendRequest('orders/create', $data, array(
			'userauth'     => $params->get('public_id'),
			'passwordauth' => $params->get('api_secret'),
		));
		$result['link'] = $request->get('Model')->Url;

		return $result;
	}

	/**
	 * Method to set order pay status after payment.
	 *
	 * @param   array                    $input   Input data.
	 * @param   RadicalMartModelPayment  $model   RadicalMart model.
	 * @param   Registry                 $params  RadicalMart params.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function onRadicalMartCallback($input, $model, $params)
	{
		// Add logger
		Log::addLogger(array(
			'text_file'         => 'plg_radicalmart_payment_cloudpayments.php',
			'text_entry_format' => "{DATETIME}\t{CLIENTIP}\t{MESSAGE}\t{PRIORITY}"),
			Log::ALL, array('plg_radicalmart_payment_cloudpayments'));

		try
		{
			if (empty($input['TransactionId']))
			{
				throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_TRANSACTION_NOT_FOUND'));
			}

			// Get order
			if (empty($input['InvoiceId']))
			{
				throw new Exception(Text::_('COM_RADICALMART_EXPRESS_ERROR_ORDER_NOT_FOUND'));
			}
			if (!$order = $model->getOrder($input['InvoiceId']))
			{
				$messages = array();
				foreach ($model->getErrors() as $error)
				{
					$messages[] = ($error instanceof Exception) ? $error->getMessage() : $error;
				}
				if (empty($messages)) $messages[] = Text::_('COM_RADICALMART_EXPRESS_ERROR_ORDER_NOT_FOUND');

				throw new Exception(implode(PHP_EOL, $messages), 404);
			}

			// Check order payment method
			if (empty($order->payment)
				|| empty($order->payment->id)
				|| empty($order->payment->plugin)
				|| $order->payment->plugin !== 'cloudpayments') $this->setResponse();

			// Get method params
			$params = $this->getPaymentMethodParams($order->payment->id);
			if (empty($params->get('public_id')) || empty($params->get('api_secret')))
			{
				throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_EMPTY_PAYMENTS_METHOD_PARAMS'), 500);
			}

			// Get transaction
			$request      = $this->sendRequest('payments/get', array('TransactionId' => $input['TransactionId']),
				array(
					'userauth'     => $params->get('public_id'),
					'passwordauth' => $params->get('api_secret'),
				));
			$requestModel = $request->get('Model');

			// Get order
			if ($requestModel->InvoiceId !== $order->number)
			{
				Text::_('COM_RADICALMART_EXPRESS_ERROR_ORDER_NOT_FOUND');
			}

			// Set order status
			$newStatus = (int) $params->get('paid_status');
			if ($newStatus && $newStatus !== (int) $order->status->id && $requestModel->Status === 'Completed')
			{
				$model->addLog($order->id, 'cloudpayments_paid', array(
					'plugin'         => 'cloudpayments',
					'group'          => 'radicalmart_payment',
					'transaction_id' => $input['TransactionId'],
					'user_id'        => -1
				));

				if (!$model->updateStatus($order->id, $newStatus, false, -1))
				{
					$messages = array();
					foreach ($model->getErrors() as $error)
					{
						$messages[] = ($error instanceof Exception) ? $error->getMessage() : $error;
					}
					throw new Exception(implode(PHP_EOL, $messages), 500);
				}
			}
		}
		catch (Exception $e)
		{
			Log::add($e->getMessage(), Log::ERROR, 'plg_radicalmart_payment_cloudpayments');

			return $this->setResponse();
		}

		return $this->setResponse();
	}

	/**
	 * Method to display logs.
	 *
	 * @param   string  $context  Context selector string.
	 * @param   array   $log      Log data.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function onRadicalMartGetOrderLogs($context = null, &$log = array())
	{
		if ($log['action'] === 'cloudpayments_paid')
		{
			$log['action_text'] = Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_LOGS_CLOUDPAYMENTS_PAID');
			if (!empty($log['transaction_id']))
			{
				$log['message'] = Text::sprintf('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_LOGS_CLOUDPAYMENTS_PAID_MESSAGE',
					$log['transaction_id']);
			}
		}
	}

	/**
	 * Method to create order in RadicalMart Express.
	 *
	 * @param   object    $order   Order data object.
	 * @param   Registry  $params  RadicalMart Express component params.
	 * @param   array     $links   RadicalMart Express plugin links.
	 *
	 * @throws  Exception
	 *
	 * @return  array  Payment redirect data on success.
	 *
	 * @since   1.0.0
	 */
	public function onRadicalMartExpressPay($order, $links, $params)
	{
		$result = array(
			'pay_instant' => ($params->get('cloudpayments_pay_instant', 1)),
			'link'        => false,
		);

		$invoiceId       = $order->number;
		$customerReceipt = new stdClass();
		if ((int) $params->get('cloudpayments_taxation_system', -1) !== -1)
		{
			$customerReceipt->taxationSystem = $params->get('cloudpayments_taxation_system', 0);
		}
		if ($params->get('cloudpayments_calculation_place'))
		{
			$customerReceipt->calculationPlace = $params->get('cloudpayments_calculation_place');
		}

		// Prepare products
		$customerReceipt->items = array();
		foreach ($order->products as $product)
		{
			$item                  = new stdClass();
			$item->label           = $product->title;
			$item->price           = $product->order['base'];
			$item->quantity        = $product->order['quantity'];
			$item->amount          = $product->order['sum_final'];
			$item->method          = (int) $params->get('cloudpayments_kassa_method', 0);
			$item->object          = (int) $params->get('cloudpayments_kassa_object', 1);
			$item->measurementUnit = 'шт';
			if ((int) $params->get('cloudpayments_vat', -1) !== -1) $item->vat = $params->get('cloudpayments_vat');

			$customerReceipt->items[] = $item;
		}

		// Prepare amounts
		$amounts                  = new stdClass();
		$amounts->electronic      = $order->total['final'];
		$amounts->advancePayment  = 0;
		$amounts->credit          = 0;
		$amounts->provision       = 0;
		$customerReceipt->amounts = $amounts;

		// Prepare data
		$data = array(
			'Amount'             => $order->total['final'],
			'Currency'           => $params->get('cloudpayments_currency', $order->currency['code']),
			'Description'        => $order->title,
			'InvoiceId'          => $invoiceId,
			'SuccessRedirectUrl' => $links['success'] . '/' . $order->number,
			'FailRedirectUrl'    => $links['error'] . '/' . $order->number,
		);

		// Set contacts
		if (!empty($order->contacts))
		{
			if (!empty($order->contacts['email']))
			{
				$data['Email']          = $order->contacts['email'];
				$data['SendEmail']      = ($params->get('cloudpayments_send_email', 1)) ? true : false;
				$customerReceipt->email = $order->contacts['email'];
			}

			if (!empty($order->contacts['phone']))
			{
				$phone                  = RadicalMartHelperUser::cleanPhone($order->contacts['phone']);
				$data['Phone']          = $phone;
				$data['SendSms']        = ($params->get('cloudpayments_send_sms', 1)) ? true : false;
				$customerReceipt->phone = $phone;
			}
		}

		$cloudPayments                  = new stdClass();
		$cloudPayments->InvoiceId       = $invoiceId;
		$cloudPayments->Type            = 'Income';
		$cloudPayments->Inn             = $params->get('cloudpayments_inn');
		$cloudPayments->customerReceipt = $customerReceipt;

		// Add recent data
		$jsonData                = new stdClass();
		$jsonData->cloudPayments = $cloudPayments;
		$data['JsonData']        = (new Registry($jsonData))->toString('json', array('bitmask' => JSON_UNESCAPED_UNICODE));

		// Create transaction request
		$request        = $this->sendRequest('orders/create', $data, array(
			'userauth'     => $params->get('cloudpayments_public_id'),
			'passwordauth' => $params->get('cloudpayments_api_secret'),
		));
		$result['link'] = $request->get('Model')->Url;

		return $result;
	}

	/**
	 * Method to set order pay status after payment.
	 *
	 * @param   array                           $input   Input data.
	 * @param   RadicalMartExpressModelPayment  $model   RadicalMartExpress model.
	 * @param   Registry                        $params  RadicalMartExpress params.
	 *
	 * @since  1.0.0
	 */
	public function onRadicalMartExpressCallback($input, $model, $params)
	{
		// Add logger
		Log::addLogger(array(
			'text_file'         => 'plg_radicalmart_payment_cloudpayments.php',
			'text_entry_format' => "{DATETIME}\t{CLIENTIP}\t{MESSAGE}\t{PRIORITY}"),
			Log::ALL, array('plg_radicalmart_payment_cloudpayments'));

		try
		{
			if (empty($input['TransactionId']))
			{
				throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_TRANSACTION_NOT_FOUND'));
			}

			// Get transaction
			$request      = $this->sendRequest('payments/get', array('TransactionId' => $input['TransactionId']),
				array(
					'userauth'     => $params->get('cloudpayments_public_id'),
					'passwordauth' => $params->get('cloudpayments_api_secret'),
				));
			$requestModel = $request->get('Model');

			// Get order
			if (!$order = $model->getOrder($requestModel->InvoiceId))
			{
				$messages = array();
				foreach ($model->getErrors() as $error)
				{
					$messages[] = ($error instanceof Exception) ? $error->getMessage() : $error;
				}
				if (empty($messages)) $messages[] = Text::_('COM_RADICALMART_EXPRESS_ERROR_ORDER_NOT_FOUND');

				throw new Exception(implode(PHP_EOL, $messages), 404);
			}

			if ($requestModel->Status === 'Completed' && $order->status->id !== 2)
			{
				$model->addLog($order->id, 'cloudpayments_paid', array(
					'plugin'         => 'cloudpayments',
					'group'          => 'radicalmart_payment',
					'transaction_id' => $input['TransactionId'],
					'user_id'        => -1
				));

				if (!$model->updateStatus($order->id, 2, false, -1))
				{
					$messages = array();
					foreach ($model->getErrors() as $error)
					{
						$messages[] = ($error instanceof Exception) ? $error->getMessage() : $error;
					}
					throw new Exception(implode(PHP_EOL, $messages), 500);
				}
			}
		}
		catch (Exception $e)
		{
			Log::add($e->getMessage(), Log::ERROR, 'plg_radicalmart_payment_cloudpayments');

			return $this->setResponse();
		}

		return $this->setResponse();
	}

	/**
	 * Method ot set CloudPayments response.
	 *
	 * @return bool
	 *
	 * @since  1.0.0
	 */
	public function setResponse()
	{
		header('Content-Type: application/json');
		echo json_encode(array('code' => 0));
		$this->app->close(200);

		return true;
	}

	/**
	 * Method to send new order notification.
	 *
	 * @param   string    $method  The api method name.
	 * @param   array     $data    Request data.
	 * @param   Registry  $access  jAtomS component params.
	 *
	 * @throws Exception
	 *
	 * @return  Registry  Response data on success.
	 *
	 * @since   1.0.0
	 */
	protected function sendRequest($method = null, $data = array(), $access = array())
	{
		if (empty($method)) throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_METHOD_NOT_FOUND'));

		if (!is_array($data)) $data = (new Registry($data))->toArray();

		$url     = 'https://api.cloudpayments.ru/' . $method;
		$data    = json_encode($data);
		$headers = array('Content-Type' => 'application/json');

		$option = new Registry($access);

		$response = (new Http($option))->post($url, $data, $headers, 20);
		if ($response->code !== 200)
		{
			preg_match('#<title>(.*)</title>#', $response->body, $matches);
			$text = (!empty($matches[1])) ? $matches[1] : 'Unknown';
			throw new Exception('CloudPayments: ' . $text, $response->code);
		}
		$response = new Registry($response->body);

		if (!$response->get('Success') && !empty($response->get('Message')))
		{
			throw new Exception('CloudPayments: ' . $response->get('Message'));
		}

		return $response;
	}

	/**
	 * Method to add download key to url.
	 *
	 * @param   string  $url      URL of file to download.
	 * @param   array   $headers  Http request headers.
	 *
	 * @since  1.0.0
	 */
	public function onRadicalMartInstallerBeforePackageDownload(&$url, &$headers)
	{
		$uri = Uri::getInstance($url);
		if ($uri->getHost() === 'radicalmart.ru' && $uri->getVar('element') === 'plg_radicalmart_payment_cloudpayments')
		{
			$component = (!empty(ComponentHelper::getComponent('com_radicalmart_express')->id)) ?
				'com_radicalmart_express' : 'com_radicalmart';
			$params    = ComponentHelper::getParams($component);


			if ($download_key = $params->get('cloudpayments_product_key', $params->get('product_key')))
			{
				$uri->setVar('download_key', $download_key);
				$url = $uri->toString();
			}
			else
			{
				$this->app->enqueueMessage(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_EMPTY_PRODUCT_KEY'), 'notice');
			}
		}

	}
}