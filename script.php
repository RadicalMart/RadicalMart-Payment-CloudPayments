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

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerHelper;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\Path;
use Joomla\Registry\Registry;

return new class () implements ServiceProviderInterface {
	/**
	 * Registers the installer service provider.
	 *
	 * @param   Container  $container  The DI container.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public function register(Container $container): void
	{
		$container->set(InstallerScriptInterface::class,
			new class ($container->get(AdministratorApplication::class)) implements InstallerScriptInterface {
				/**
				 * The application object
				 *
				 * @var  AdministratorApplication
				 *
				 * @since __DEPLOY_VERSION__
				 */
				protected AdministratorApplication $app;

				/**
				 * The Database object.
				 *
				 * @var   DatabaseDriver
				 *
				 * @since __DEPLOY_VERSION__
				 */
				protected DatabaseDriver $db;

				/**
				 * Language constant for errors.
				 *
				 * @var string
				 *
				 * @since __DEPLOY_VERSION__
				 */
				protected string $constant = "";

				/**
				 * Update methods.
				 *
				 * @var  array
				 *
				 * @since __DEPLOY_VERSION__
				 */
				protected array $updateMethods = [
					'update20'
				];

				/**
				 * Constructor.
				 *
				 * @param   AdministratorApplication  $app  The application object.
				 *
				 * @since __DEPLOY_VERSION__
				 */
				public function __construct(AdministratorApplication $app)
				{
					$this->app = $app;
					$this->db  = Factory::getContainer()->get('DatabaseDriver');
				}

				/**
				 * Function called after the extension is installed.
				 *
				 * @param   InstallerAdapter  $adapter  The adapter calling this method
				 *
				 * @return  boolean  True on success
				 *
				 * @since __DEPLOY_VERSION__
				 */
				public function install(InstallerAdapter $adapter): bool
				{
					$this->enablePlugin($adapter);

					return true;
				}

				/**
				 * Function called after the extension is updated.
				 *
				 * @param   InstallerAdapter  $adapter  The adapter calling this method
				 *
				 * @return  boolean  True on success
				 *
				 * @since __DEPLOY_VERSION__
				 */
				public function update(InstallerAdapter $adapter): bool
				{
					return true;
				}

				/**
				 * Function called after the extension is uninstalled.
				 *
				 * @param   InstallerAdapter  $adapter  The adapter calling this method
				 *
				 * @return  boolean  True on success
				 *
				 * @since __DEPLOY_VERSION__
				 */
				public function uninstall(InstallerAdapter $adapter): bool
				{
					return true;
				}

				/**
				 * Function called before extension installation/update/removal procedure commences.
				 *
				 * @param   string            $type     The type of change (install or discover_install, update, uninstall)
				 * @param   InstallerAdapter  $adapter  The adapter calling this method
				 *
				 * @return  boolean  True on success
				 *
				 * @since __DEPLOY_VERSION__
				 */
				public function preflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'update')
					{
						$folder = Path::clean(JPATH_PLUGINS . '/radicalmart_payment/cloudpayments/forms');
						if (is_dir($folder))
						{
							Folder::delete($folder);
						}
					}

					return true;
				}

				/**
				 * Function called after extension installation/update/removal procedure commences.
				 *
				 * @param   string            $type     The type of change (install or discover_install, update, uninstall)
				 * @param   InstallerAdapter  $adapter  The adapter calling this method
				 *
				 * @return  boolean  True on success
				 *
				 * @since __DEPLOY_VERSION__
				 */
				public function postflight(string $type, InstallerAdapter $adapter): bool
				{
					$installer = $adapter->getParent();
					if ($type !== 'uninstall')
					{
						$this->checkFiscalizationInstaller($installer);
						if ($type === 'update')
						{
							$this->removeLegacyFiles();
						}

						// Run updates script
						if ($type === 'update')
						{
							foreach ($this->updateMethods as $method)
							{
								if (method_exists($this, $method))
								{
									$this->$method($adapter);
								}
							}
						}
					}

					return true;
				}

				/**
				 * Enable plugin after installation.
				 *
				 * @param   InstallerAdapter  $adapter  Parent object calling object.
				 *
				 * @since __DEPLOY_VERSION__
				 */
				protected function enablePlugin(InstallerAdapter $adapter): void
				{
					// Prepare plugin object
					$plugin          = new \stdClass();
					$plugin->type    = 'plugin';
					$plugin->element = $adapter->getElement();
					$plugin->folder  = (string) $adapter->getParent()->manifest->attributes()['group'];
					$plugin->enabled = 1;

					// Update record
					$this->db->updateObject('#__extensions', $plugin, ['type', 'element', 'folder']);
				}

				/**
				 * Method to check fiscalization plugin and install if needed.
				 *
				 * @param   Installer|null  $installer  Installer calling object.
				 *
				 * @throws  \Exception
				 *
				 * @since __DEPLOY_VERSION__
				 */
				protected function checkFiscalizationInstaller(Installer $installer = null): void
				{
					try
					{
						// Find extension
						$db    = $this->db;
						$query = $db->getQuery(true)
							->select('extension_id')
							->from($db->quoteName('#__extensions'))
							->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
							->where($db->quoteName('element') . ' = ' . $db->quote('fiscalization'))
							->where($db->quoteName('folder') . ' = ' . $db->quote('radicalmart'));
						if (!$db->setQuery($query, 0, 1)->loadResult())
						{
							// Download extension
							$src  = 'https://sovmart.ru/download?element=plg_radicalmart_fiscalization';
							$dest = Path::clean($installer->getPath('source') . '/plg_radicalmart_fiscalization.zip');

							if (!$context = file_get_contents($src))
							{
								throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_TINKOFF_ERROR_FISCALIZATION_DOWNLOAD'), -1);
							}
							if (!file_put_contents($dest, $context))
							{
								throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_TINKOFF_ERROR_FISCALIZATION_DOWNLOAD'), -1);
							}

							// Install extension
							if (!$package = InstallerHelper::unpack($dest, true))
							{
								throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_TINKOFF_ERROR_FISCALIZATION_INSTALL'), -1);
							}

							if (!$package['type'])
							{
								InstallerHelper::cleanupInstall('', $package['extractdir']);

								throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_TINKOFF_ERROR_FISCALIZATION_INSTALL'), -1);
							}

							$installer = Installer::getInstance();
							$installer->setPath('source', $package['dir']);
							if (!$installer->findManifest())
							{
								InstallerHelper::cleanupInstall('', $package['extractdir']);

								throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_TINKOFF_ERROR_FISCALIZATION_INSTALL'), -1);
							}

							if (!$installer->install($package['dir']))
							{
								InstallerHelper::cleanupInstall('', $package['extractdir']);

								throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_TINKOFF_ERROR_FISCALIZATION_INSTALL'), -1);
							}

							InstallerHelper::cleanupInstall('', $package['extractdir']);
						}
					}
					catch (Exception $e)
					{
						$this->app->enqueueMessage($e->getMessage(), 'error');
					}
				}

				/**
				 * Plugin 1.x-> 2.x Updater
				 *
				 * @since __DEPLOY_VERSION__
				 */
				protected function update20(): void
				{
					$db      = $this->db;
					$mapping = [
						'payment_available'               => 'statuses_available',
						'paid_status'                     => 'statuses_paid',
						'cloudpayments_public_id'         => 'public_id',
						'cloudpayments_api_secret'        => 'api_secret',
						'cloudpayments_inn'               => 'inn',
						'cloudpayments_taxation_system'   => 'taxation_system',
						'cloudpayments_calculation_place' => 'calculation_place',
						'cloudpayments_send_email'        => 'send_email',
						'cloudpayments_send_sms'          => 'send_sms'
					];
					if (ComponentHelper::isEnabled('com_radicalmart'))
					{
						$query = $db->createQuery()
							->select(['id', 'params'])
							->from($db->quoteName('#__radicalmart_payment_methods'))
							->where($db->quoteName('plugin') . ' = ' . $db->quote('cloudpayments'));
						foreach ($db->setQuery($query)->loadObjectList() as $method)
						{
							$method->params = new Registry($method->params);
							$update         = false;
							foreach ($mapping as $old => $new)
							{
								if ($method->params->exists($old))
								{
									if (!$method->params->exists($new))
									{
										$method->params->set($new, $method->params->get($old));
									}
									$method->params->remove($old);
									$update = true;
								}
							}

							if ($update)
							{
								$method->params = $method->params->toString();
								$db->updateObject('#__radicalmart_payment_methods', $method, 'id');
							}
						}
					}

					if (ComponentHelper::isEnabled('com_radicalmart_express') && ComponentHelper::getParams('com_radicalmart_express')->get('payment_method_plugin') === 'cloudpayments')
					{
						$query             = $db->createQuery()
							->select(['extension_id', 'params'])
							->from($db->quoteName('#__extensions'))
							->where($db->quoteName('element') . ' = ' . $db->quote('com_radicalmart_express'));
						$extension         = $db->setQuery($query, 0, 1)->loadObject();
						$extension->params = new Registry($extension->params);
						$update            = false;
						foreach ($mapping as $old => $new)
						{
							if ($extension->params->exists($old))
							{

								if (!$extension->params->exists('payment_method_params.' . $new))
								{
									$extension->params->set('payment_method_params.' . $new, $extension->params->get($old));
								}
								$extension->params->remove($old);
								$update = true;
							}
						}

						if ($update)
						{
							$extension->params = $extension->params->toString();
							$db->updateObject('#__extensions', $extension, 'extension_id');
						}
					}
				}

				/**
				 * Remove only files replaced by the namespaced plugin and its new forms and language files.
				 *
				 * @throws \Joomla\Filesystem\Exception\FilesystemException If a replaced legacy file cannot be deleted.
				 *
				 * @since __DEPLOY_VERSION__
				 */
				protected function removeLegacyFiles(): void
				{
					$root  = JPATH_PLUGINS . '/radicalmart_payment/cloudpayments';
					$files = [
						$root . '/cloudpayments.php',
						$root . '/forms/paymentmethod.xml',
						$root . '/forms/express.xml'
					];

					foreach (['en-GB', 'ru-RU'] as $tag)
					{
						$files[] = JPATH_ADMINISTRATOR . '/language/' . $tag . '/' . $tag . '.plg_radicalmart_payment_cloudpayments.ini';
						$files[] = JPATH_ADMINISTRATOR . '/language/' . $tag . '/' . $tag . '.plg_radicalmart_payment_cloudpayments.sys.ini';
					}

					foreach ($files as $file)
					{
						if (is_file($file))
						{
							File::delete($file);
						}
					}
				}
			});
	}
};