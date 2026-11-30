<?php

class mf_cache
{
	public $post_type = __CLASS__;
	public $upload_path;
	public $upload_url;
	public $clean_url;
	public $clean_url_orig;
	public $site_url;
	public $site_url_clean;
	public $file_name_xtra = "";
	public $dir2create = "";
	public $file_address = "";
	public $access_log_dir_base;
	public $setting_cache_access_log = '';
	public $file_suffix = "";
	public $errors_style = "";
	public $upload_path_style;
	public $upload_url_style;
	public $errors_script;
	public $upload_path_script;
	public $upload_url_script;
	public $http_host = "";
	public $request_uri = "";
	public $file_amount_type;
	public $file_amount = 0;
	public $file_amount_first = [];
	public $file_amount_last = [];
	public $api_action;

	public $default_expires_months = 12;
	public $file_expires_hours = 48;
	public $api_expires_minutes = 15;

	function __construct()
	{
		list($this->upload_path, $this->upload_url) = get_uploads_folder($this->post_type);

		/*if(get_site_option('setting_cache_debug') == 'yes')
		{
			do_log(__FUNCTION__.": ".$this->post_type);
		}*/

		$this->clean_url = $this->clean_url_orig = get_site_url_clean(array('trim' => "/"));

		$this->site_url = get_site_url();
		$this->site_url_clean = remove_protocol(array('url' => $this->site_url, 'clean' => true));

		$this->access_log_dir_base = $this->upload_path."access_[date]".(defined('NONCE_SALT') ? "_".md5(NONCE_SALT) : '').".log";
	}

	function get_access_log_for_select()
	{
		return array(
			'get' => __("Get", 'lang_cache'),
			'ignore_low' => __("Ignore", 'lang_cache')." (".__("Low", 'lang_cache').")",
			'ignore_medium' => __("Ignore", 'lang_cache')." (".__("Medium", 'lang_cache').")",
			'ignore_high' => __("Ignore", 'lang_cache')." (".__("High", 'lang_cache').")",
			'404' => __("404", 'lang_cache'),
			'set' => __("Set", 'lang_cache'),
		);
	}

	function check_file_date($data)
	{
		$this->file_amount++;

		$file_date_time = date("Y-m-d H:i:s", filemtime($data['file']));

		if(count($this->file_amount_first) == 0 || $file_date_time < $this->file_amount_first['date'])
		{
			$this->file_amount_first = array(
				'file' => $data['file'],
				'date' => $file_date_time,
			);
		}

		if(count($this->file_amount_last) == 0 || $file_date_time > $this->file_amount_last['date'])
		{
			$this->file_amount_last = array(
				'file' => $data['file'],
				'date' => $file_date_time,
			);
		}
	}

	function get_file_amount_callback($data)
	{
		if(file_exists($data['file']))
		{
			switch(get_file_suffix($data['file']))
			{
				case 'log':
					if($this->file_amount_type == 'log')
					{
						$this->check_file_date($data);
					}
				break;

				default:
					if($this->file_amount_type == 'html')
					{
						$this->check_file_date($data);
					}
				break;
			}
		}
	}

	function get_file_amount($data = [])
	{
		if(!isset($data['path'])){		$data['path'] = $this->upload_path.trim($this->clean_url_orig, "/");}
		if(!isset($data['type'])){		$data['type'] = 'html';}

		$this->file_amount_type = $data['type'];
		$this->file_amount = 0;
		$this->file_amount_first = $this->file_amount_last = [];
		get_file_info(array('path' => $data['path'], 'callback' => array($this, 'get_file_amount_callback')));

		return $this->file_amount;
	}

	function delete_file_callback($data)
	{
		if(!isset($data['time_limit'])){		$data['time_limit'] = (DAY_IN_SECONDS * 2);}
		if(!isset($data['time_limit_api'])){	$data['time_limit_api'] = HOUR_IN_SECONDS;}
		if(!isset($data['time_limit_log'])){	$data['time_limit_log'] = MONTH_IN_SECONDS;}

		if(file_exists($data['file']))
		{
			$time_now = time();
			$time_file = filemtime($data['file']);
			$file_suffix = get_file_suffix($data['file'], true);

			switch($file_suffix)
			{
				case 'html':
				case 'css':
				case 'js':
					if(file_exists($data['file']) && ($data['time_limit'] == 0 || ($time_now - $time_file >= $data['time_limit'])))
					{
						@unlink($data['file']);
					}
				break;

				case 'json':
					if(file_exists($data['file']) && ($data['time_limit_api'] == 0 || ($time_now - $time_file >= $data['time_limit_api'])))
					{
						@unlink($data['file']);
					}
				break;

				case 'log':
					if(file_exists($data['file']) && ($data['time_limit_log'] == 0 || ($time_now - $time_file >= $data['time_limit_log'])))
					{
						@unlink($data['file']);
					}
				break;

				default:
					//do_log(__FUNCTION__.": Unknown file type (".$data['file']." -> ".$file_suffix.")", 'publish', false);

					if(file_exists($data['file']) && ($data['time_limit'] == 0 || ($time_now - $time_file >= $data['time_limit'])))
					{
						@unlink($data['file']);
					}
				break;
			}
		}
	}

	// Can be replaced by delete_empty_folder_callback in MF Base
	function delete_empty_folder_callback($data)
	{
		$folder = $data['path']."/".$data['child'];

		if(file_exists($folder) && is_dir($folder) && is_array(scandir($folder)) && count(scandir($folder)) == 2)
		{
			rmdir($folder);
		}
	}

	function do_clear($data = [])
	{
		if(!isset($data['path'])){				$data['path'] = $this->upload_path.trim($this->clean_url_orig, "/");}
		if(!isset($data['time_limit'])){		$data['time_limit'] = 0;}
		if(!isset($data['time_limit_api'])){	$data['time_limit_api'] = ($data['time_limit'] * 60);}
		if(!isset($data['allow_depth'])){		$data['allow_depth'] = true;}

		$file_amount = $this->get_file_amount($data);

		if($file_amount > 0)
		{
			// Delete files
			#########################
			$data_temp = $data;
			$data_temp['callback'] = array($this, 'delete_file_callback');

			get_file_info($data_temp);
			#########################

			// Delete empty folders
			#########################
			$data_temp = $data;

			if(function_exists('delete_empty_folder_callback'))
			{
				$data_temp['folder_callback'] = 'delete_empty_folder_callback';
			}

			else
			{
				$data_temp['folder_callback'] = array($this, 'delete_empty_folder_callback');
			}

			get_file_info($data_temp);
			#########################

			$file_amount = $this->get_file_amount($data);

			if(file_exists($data['path']) && $file_amount == 0)
			{
				@rmdir($data['path']);
			}
		}

		return $file_amount;
	}

	function cron_base()
	{
		global $globals, $obj_base;

		$obj_cron = new mf_cron();
		$obj_cron->start(__CLASS__);

		if($obj_cron->is_running == false)
		{
			// Read access log
			############################
			if($this->setting_cache_access_log == '')
			{
				$this->setting_cache_access_log = get_site_option_or_default('setting_cache_access_log', []);
			}

			if(count($this->setting_cache_access_log) > 0)
			{
				// Daily report
				########################
				$date_fetch = date("Y-m-d", strtotime("-24 hour"));
				$amount_limit = 100;

				if(get_site_option('option_cache_access_log_read_daily') < $date_fetch)
				{
					$file_dir = str_replace("[date]", $date_fetch, $this->access_log_dir_base);

					$file_content = trim(get_file_content(array('file' => $file_dir)));

					if($file_content != '')
					{
						$arr_report = [];

						$arr_rows = explode("\n", $file_content);

						foreach($arr_rows as $str_row)
						{
							list($access_date, $access_type, $access_ip, $access_url) = explode(";", $str_row, 4);

							if(!isset($arr_report[$access_ip]))
							{
								$arr_report[$access_ip] = array(
									'amount' => 0,
									'data' => [],
								);
							}

							$arr_report[$access_ip]['amount']++;
							$arr_report[$access_ip]['data'][] = array(
								'date' => $access_date,
								'type' => $access_type,
								'url' => $access_url,
							);
						}

						$arr_report = $obj_base->array_sort(array('array' => $arr_report, 'on' => 'amount', 'order' => 'desc', 'keep_index' => true));

						foreach($arr_report as $key => $arr_value)
						{
							if($key > 5 || $arr_value['amount'] < $amount_limit)
							{
								unset($arr_report[$key]);
							}

							else
							{
								unset($arr_report[$key]['data']);
							}
						}

						/*if(count($arr_report) > 0)
						{
							do_log(__FUNCTION__." - Access Log - ".$date_fetch.":  ".var_export($arr_report, true));
						}*/

						update_site_option('option_cache_access_log_read_daily', $date_fetch);
					}
				}
				########################

				// Restrict in .htaccess
				########################
				$date_fetch = date("Y-m-d");
				$check_interval = 10;
				$amount_limit = 100;
				$time_limit = 20;

				if(get_site_option('option_cache_access_log_read') < date("Y-m-d H:i:s", strtotime("-".$check_interval." minute")) && (!is_multisite() || is_main_site())) // update_config() checks this so has to be here until I add an override just for this
				{
					$file_dir = str_replace("[date]", $date_fetch, $this->access_log_dir_base);

					$file_content = trim(get_file_content(array('file' => $file_dir)));

					if($file_content != '')
					{
						$arr_report = [];

						$arr_rows = explode("\n", $file_content);

						foreach($arr_rows as $str_row)
						{
							list($access_date, $access_type, $access_ip, $access_url) = explode(";", $str_row, 4);

							if($access_date > date("Y-m-d H:i:s", strtotime("-".$time_limit." minute")))
							{
								if(!isset($arr_report[$access_ip]))
								{
									$arr_report[$access_ip] = array(
										'amount' => 0,
										'data' => [],
									);
								}

								$arr_report[$access_ip]['amount']++;
								$arr_report[$access_ip]['data'][] = array(
									'date' => $access_date,
									'type' => $access_type,
									'url' => $access_url,
								);
							}
						}

						$arr_report = $obj_base->array_sort(array('array' => $arr_report, 'on' => 'amount', 'order' => 'desc', 'keep_index' => true));

						foreach($arr_report as $key => $arr_value)
						{
							if($arr_value['amount'] < $amount_limit)
							{
								unset($arr_report[$key]);
							}

							else
							{
								unset($arr_report[$key]['data']);
							}
						}

						$html = $update_with = "";

						if(count($arr_report) > 0)
						{
							switch($obj_base->get_server_type())
							{
								default:
								case 'apache':
									$update_with = "<RequireAll>\r\n"
									."Require all granted\r\n";

									foreach($arr_report as $key => $arr_value)
									{
										$update_with .= "Require not ip ".$key."\r\n";
									}

									$update_with .= "</RequireAll>";
								break;

								case 'nginx':
									// What do I do here?
									$update_with = "";
								break;
							}

							$html = $obj_base->update_config(array(
								'plugin_name' => "MF Access Log",
								'file' => ABSPATH.".htaccess",
								'update_with' => $update_with,
								'auto_update' => true,
							));

							if(get_site_option('setting_cache_debug') == 'yes')
							{
								if($html == '')
								{
									do_log(__FUNCTION__." - Access Log: ".var_export($arr_report, true)." so I added ".htmlspecialchars($update_with)." to .htaccess");
								}

								else
								{
									do_log(__FUNCTION__." - Access Log: ".var_export($arr_report, true)." but I could not add ".htmlspecialchars($update_with)." to .htaccess (".htmlspecialchars($html).")");
								}
							}
						}

						else
						{
							$html = $obj_base->update_config(array(
								'plugin_name' => "MF Access Log",
								'file' => ABSPATH.".htaccess",
								'update_with' => $update_with,
								'auto_update' => true,
							));

							//do_log(__FUNCTION__." - Access Log: Empty so I removed MF Access Log from .htaccess");
						}

						update_site_option('option_cache_access_log_read', current_time('mysql'));
					}
				}
				########################
			}
			############################

			// Clear old cache
			############################
			if(get_option('setting_cache_activate') == 'yes' || get_option('setting_cache_activate_api') == 'yes')
			{
				$this->do_clear(array(
					'path' => $this->upload_path,
					'time_limit' => (HOUR_IN_SECONDS * $this->file_expires_hours),
					'time_limit_api' => (MINUTE_IN_SECONDS * $this->api_expires_minutes),
				));
			}

			else
			{
				$this->do_clear();
			}
			############################

			mf_uninstall_plugin(array(
				'options' => array('setting_activate_compress', 'setting_activate_logged_in_cache', 'setting_cache_browser_expires', 'setting_compress_html', 'setting_merge_css', 'setting_merge_js', 'setting_load_js', 'setting_appcache_pages', 'setting_appcache_pages_old', 'setting_appcache_pages_url', 'setting_cache_js_cache', 'setting_cache_js_cache_pages', 'setting_cache_js_cache_timeout', 'setting_cache_admin_expires', 'setting_cache_admin_group_by', 'setting_cache_admin_pages', 'setting_appcache_activate', 'setting_cache_prepopulate', 'option_cache_prepopulated', 'option_cache_prepopulated_length', 'option_cache_prepopulated_one', 'option_cache_prepopulated_total', 'setting_cache_api_expires', 'setting_cache_expires', 'setting_cache_combine', 'setting_cache_extract_inline'),
			));
		}

		$obj_cron->end();
	}

	function get_ignore()
	{
		$arr_ignore = array(
			array('rule' => '?', 'log_level' => 'low'),
			array('rule' => '/.', 'log_level' => 'low'),
			array('rule' => 'author=', 'log_level' => 'medium'),
			array('rule' => 'callback=', 'log_level' => 'medium'),
			array('rule' => 'favicon.', 'log_level' => 'low'),
			array('rule' => 'fbclid=', 'log_level' => 'low'),
			array('rule' => 'gad_source=', 'log_level' => 'low'),
			array('rule' => 'gclid=', 'log_level' => 'low'),
			array('rule' => 'pass=', 'log_level' => 'medium'),
			//array('rule' => 'plugins', 'log_level' => 'low'), // Then all /api/ in /plugins/ will be ignored
			//array('rule' => 'redirect_to=', 'log_level' => 'low'),
			array('rule' => 'robots.txt', 'log_level' => 'low'),
			array('rule' => 'tel:', 'log_level' => 'low'),
			array('rule' => 'token=', 'log_level' => 'medium'),
			array('rule' => 'upgrade.', 'log_level' => 'high'),
			array('rule' => 'upload.', 'log_level' => 'high'),
			//array('rule' => 'uploads/', 'log_level' => 'low'), // Then all cache will be ignored
			array('rule' => 'var_dump', 'log_level' => 'high'),
			array('rule' => 'wp-add.', 'log_level' => 'high'),
			array('rule' => 'wp-activate.', 'log_level' => 'high'),
			array('rule' => 'wp-cron.', 'log_level' => 'medium'),
			array('rule' => 'wp-json', 'log_level' => 'low'),
			array('rule' => 'wp-login.', 'log_level' => 'low'),
			array('rule' => 'wp-signup.', 'log_level' => 'low'),
			array('rule' => 'wp-sitemap', 'log_level' => 'low'),
			// These is already ignored in .htaccess by MF Base but just in case
			array('rule' => 'debug.log', 'log_level' => 'high'),
			array('rule' => 'license.txt', 'log_level' => 'low'),
			array('rule' => 'readme.html', 'log_level' => 'low'),
			array('rule' => 'wp-config.php', 'log_level' => 'high'),
			array('rule' => 'wp-config-sample.php', 'log_level' => 'high'),
			array('rule' => 'xmlrpc.php', 'log_level' => 'high'),
		);

		return $arr_ignore;
	}

	function create_access_log($data)
	{
		if($this->setting_cache_access_log == '')
		{
			$this->setting_cache_access_log = get_site_option_or_default('setting_cache_access_log', []);
		}

		if(in_array($data['type'], $this->setting_cache_access_log) && is_user_logged_in() == false)
		{
			$success = set_file_content(array('file' => str_replace("[date]", date("Y-m-d"), $this->access_log_dir_base), 'mode' => 'a', 'content' => date("H:i:s").";".$data['type'].";".apply_filters('get_current_visitor_ip', "").";".$this->clean_url."\n"));
		}
	}

	function set_cache($out)
	{
		$dir2create_orig = "";

		if(is_404() && $this->request_uri != "/")
		{
			$dir2create_orig = $this->dir2create;
			$file_address_orig = $this->file_address;

			// Without this, some part of the ABSPATH might be replaced with 404
			$this->dir2create = str_replace($this->upload_path, "[ABSPATH]", $this->dir2create);
			$this->file_address = str_replace($this->upload_path, "[ABSPATH]", $this->file_address);

			$this->dir2create = str_replace($this->request_uri, "/404/", $this->dir2create);
			$this->file_address = str_replace($this->request_uri, "/404/", $this->file_address);

			// ...and a reset
			$this->dir2create = str_replace("[ABSPATH]", $this->upload_path, $this->dir2create);
			$this->file_address = str_replace("[ABSPATH]", $this->upload_path, $this->file_address);

			if(substr($this->dir2create, 0, 5) == "/404/")
			{
				do_log(__FUNCTION__.":".__LINE__." - dir2create is wrong: '".$dir2create_orig."' (".$this->request_uri.") -> '".$this->dir2create."'");
			}

			if(strpos($this->dir2create, "/wp-content/404/") !== false)
			{
				do_log(__FUNCTION__.":".__LINE__." - dir2create is wrong: '".$dir2create_orig."' (".$this->request_uri.") -> '".$this->dir2create."'");
			}

			if(substr($this->file_address, 0, 5) == "/404/")
			{
				do_log(__FUNCTION__.":".__LINE__." - file_address is wrong: '".$file_address_orig."' (".$this->request_uri.") -> '".$this->file_address."'");
			}

			if(strpos($this->file_address, "/wp-content/404/") !== false)
			{
				do_log(__FUNCTION__.":".__LINE__." - file_address is wrong: '".$file_address_orig."' (".$this->request_uri.") -> '".$this->file_address."'");
			}

			$this->create_access_log(array('type' => '404'));
		}

		else
		{
			$this->create_access_log(array('type' => 'set'));
		}

		if(strlen($out) > 0)
		{
			if($this->is_url_allowed($this->dir2create))
			{
				if($dir2create_orig != "" && $dir2create_orig != $this->dir2create && file_exists($dir2create_orig) && file_exists($this->dir2create))
				{
					@symlink($this->dir2create, $dir2create_orig);
				}

				switch($this->file_suffix)
				{
					case 'html':
						$out = $this->compress_html($out);
					break;
				}

				$is_password_protected = $this->is_password_protected();

				if($is_password_protected != '')
				{
					$type = "not_saved_".$is_password_protected;
				}

				else
				{
					$success = set_file_content(array('file' => $this->file_address, 'mode' => 'w', 'content' => $out, 'log' => false));

					if($success)
					{
						$type = 'dynamic_saved';
					}

					else
					{
						$type = 'dynamic_failed';
					}
				}
			}

			else
			{
				$type = 'no_file';
			}
		}

		else
		{
			$type = 'no_content';
		}

		if(get_site_option('setting_cache_debug') == 'yes')
		{
			switch($this->file_suffix)
			{
				case 'html':
					$out .= "<!-- Cache Set - ".$type.": ".current_time('mysql')." -->";
				break;

				case 'json':
					$arr_json = json_decode($out, true);
					$arr_json[$type] = current_time('mysql');
					$out = json_encode($arr_json);
				break;
			}
		}

		return $out;
	}

	function get_or_set_api_content()
	{
		global $obj_base;

		if(get_option('setting_cache_activate_api', get_option('setting_cache_activate')) == 'yes')
		{
			// Update alternatives to choose from
			##########################
			$option_cache_api_include = get_option('option_cache_api_include', []);

			if(!isset($option_cache_api_include[$this->api_action]))
			{
				$option_cache_api_include[$this->api_action] = array(
					'action' => $this->api_action,
					'last_used' => date('Y-m-d H:i:s'),
				);

				$option_cache_api_include = $obj_base->array_sort(array('array' => $option_cache_api_include, 'on' => 'action', 'order' => 'asc', 'keep_index' => true));
			}

			else
			{
				$option_cache_api_include[$this->api_action]['last_used'] = date('Y-m-d H:i:s');
			}

			update_option('option_cache_api_include', $option_cache_api_include, false);
			##########################

			$setting_cache_api_include = get_option_or_default('setting_cache_api_include', []);

			if(in_array($this->api_action, $setting_cache_api_include))
			{
				$this->file_suffix = 'json';

				$this->parse_file_address(array('file_name' => "ajax_".$this->api_action));

				if($this->file_address != '' && strlen($this->file_address) <= 255)
				{
					if(file_exists(realpath($this->file_address)) && filesize($this->file_address) > 0)
					{
						$out = $this->get_cache();

						echo $out;
						exit;
					}

					else
					{
						ob_start(array($this, 'set_cache'));
					}
				}
			}
		}
	}

	function is_cache_active()
	{
		return (get_option('setting_cache_activate') == 'yes' && is_admin() == false && apply_filters('filter_is_user_logged_in', is_user_logged_in()) != true);
	}

	function init()
	{
		load_plugin_textdomain('lang_cache', false, str_replace("/include", "", dirname(plugin_basename(__FILE__)))."/lang/");

		$this->api_action = check_var('action');

		if(strpos(rtrim($_SERVER['REQUEST_URI'], '/'), '/admin-ajax.php') !== false && $this->api_action != '')
		{
			$this->get_or_set_api_content();
		}

		else if(is_admin() == false)
		{
			if($this->is_cache_active())
			{
				$this->fetch_request();
				$this->get_or_set_file_content();
			}
		}
	}

	function wp_before_admin_bar_render()
	{
		global $wp_admin_bar;

		if(IS_ADMINISTRATOR && $this->get_file_amount() > 0)
		{
			$wp_admin_bar->add_node(array(
				'id' => 'cache',
				'title' => "<a href='#api_cache_clear' class='color_red api_cache_clear'>".__("Clear Cache", 'lang_cache')."</a>",
			));
		}
	}

	function settings_cache()
	{
		$options_area_orig = $options_area = __FUNCTION__;

		add_settings_section($options_area, "", array($this, $options_area."_callback"), BASE_OPTIONS_PAGE);

		$arr_settings = [];

		$setting_cache_activate = get_option('setting_cache_activate');

		$arr_settings['setting_cache_activate'] = __("Activate", 'lang_cache');

		if($setting_cache_activate == 'yes')
		{
			/*if(is_plugin_active("woocommerce/woocommerce.php"))
			{
				delete_option('setting_cache_combine');
				delete_option('setting_cache_extract_inline');
			}

			else
			{
				$arr_settings['setting_cache_combine'] = "- ".__("Merge Files", 'lang_cache');

				if(get_option('setting_cache_combine') == 'yes')
				{
					$arr_settings['setting_cache_extract_inline'] = "- ".__("Extract Inline", 'lang_cache');
				}

				else
				{
					delete_option('setting_cache_extract_inline');
				}
			}*/

			$arr_settings['setting_cache_activate_api'] = __("Activate", 'lang_cache')." (".__("API", 'lang_cache').")";

			if(get_option('setting_cache_activate_api') == 'yes')
			{
				$option_cache_api_include = get_option('option_cache_api_include', []);

				if(count($option_cache_api_include) > 0)
				{
					$arr_settings['setting_cache_api_include'] = "- ".__("Include", 'lang_cache');
				}
			}

			else
			{
				delete_option('option_cache_api_include');
				delete_option('setting_cache_api_include');
			}

			$arr_settings['setting_cache_access_log'] = __("Access Log", 'lang_cache');

			if($setting_cache_activate == 'yes')
			{
				$arr_settings['setting_cache_debug'] = __("Debug", 'lang_cache');
			}

			else
			{
				delete_option('setting_cache_debug');
			}
		}

		else
		{
			//delete_option('setting_cache_combine');
			//delete_option('setting_cache_extract_inline');
			delete_option('setting_cache_activate_api');
			delete_option('setting_cache_api_include');
			delete_option('setting_cache_debug');
		}

		show_settings_fields(array('area' => $options_area, 'object' => $this, 'settings' => $arr_settings));
	}

	function settings_cache_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);

		echo settings_header($setting_key, __("Cache", 'lang_cache'));
	}

		function setting_cache_activate_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option_or_default($setting_key, 'no');

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option));

			$file_amount = $file_amount_all = $this->get_file_amount();

			if(IS_SUPER_ADMIN)
			{
				$file_amount_all = $this->get_file_amount(array('path' => $this->upload_path));
			}

			if($file_amount > 0 || $file_amount_all > 0)
			{
				echo "<div".get_form_button_classes().">";

					if($file_amount > 0)
					{
						echo show_button(array('type' => 'button', 'name' => 'btnCacheClear', 'text' => __("Clear", 'lang_cache'), 'class' => 'button-secondary api_cache_clear'));
					}

					if(IS_SUPER_ADMIN && $file_amount_all > $file_amount)
					{
						echo " ".show_button(array('type' => 'button', 'name' => 'btnCacheClearAll', 'text' => __("Clear All Sites", 'lang_cache'), 'class' => 'button-secondary'));
					}

				echo "</div>
				<p class='api_cache_info'>".apply_filters('get_loading_animation', '')."</p>";
			}
		}

		/*function setting_cache_combine_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option_or_default($setting_key, 'no');

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option));
		}*/

		/*function setting_cache_extract_inline_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option_or_default($setting_key, 'no');

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option));
		}*/

		function setting_cache_activate_api_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option_or_default($setting_key, 'no');

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option));
		}

		function setting_cache_api_include_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option_or_default($setting_key, []);

			$option_cache_api_include = get_option('option_cache_api_include', []);

			if(count($option_cache_api_include) > 0)
			{
				$arr_data = [];

				foreach($option_cache_api_include as $key => $arr_value)
				{
					if(isset($arr_value['last_used']) && $arr_value['last_used'] > date("Y-m-d H:i:s", strtotime("-1 month")))
					{
						$arr_data[$key] = $arr_value['action'];
					}

					else
					{
						unset($option_cache_api_include[$key]);
						update_option('option_cache_api_include', $option_cache_api_include, false);
					}
				}

				echo show_select(array('data' => $arr_data, 'name' => $setting_key."[]", 'value' => $option));
			}

			else
			{
				echo "<p>".__("No API calls have been made so far. Come back in a while, then you will be able to choose which ones to cache.", 'lang_cache')."</p>";
			}
		}

		function get_file_dates()
		{
			$out = "";

			if(count($this->file_amount_first) > 0 && $this->file_amount_first['date'] > DEFAULT_DATE)
			{
				$file_amount_first_formatted = format_date($this->file_amount_first['date']);
				$file_amount_last_formatted = format_date($this->file_amount_last['date']);

				$out .= " (<span title='".$this->file_amount_first['file']."'>".$file_amount_first_formatted."</span>";

					if($this->file_amount_last['date'] > $this->file_amount_first['date'] && $file_amount_last_formatted != $file_amount_first_formatted)
					{
						$out .= " - <span title='".$this->file_amount_last['file']."'>".$file_amount_last_formatted."</span>";
					}

				$out .= ")";
			}

			return $out;
		}

		function setting_cache_access_log_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			settings_save_site_wide($setting_key);
			$option = get_site_option_or_default($setting_key, get_option_or_default($setting_key, []));

			echo show_select(array('data' => $this->get_access_log_for_select(), 'name' => $setting_key."[]", 'value' => $option));

			$file_amount = $this->get_file_amount(array('path' => $this->upload_path, 'type' => 'log'));

			if(is_array($option) && count($option) > 0 || $file_amount > 0)
			{
				echo "<p>".sprintf(__("%d log files", 'lang_cache'), $file_amount).$this->get_file_dates()."</p>";
			}
		}

		function setting_cache_debug_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			settings_save_site_wide($setting_key);
			$option = get_site_option_or_default($setting_key, get_option_or_default($setting_key, 'no'));

			list($option, $description) = setting_time_limit(array('key' => $setting_key, 'value' => $option, 'return' => 'array'));

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option, 'description' => $description));

			if($option == 'yes')
			{
				echo "<div".get_form_button_classes().">"
					.show_button(array('type' => 'button', 'name' => 'btnCacheTest', 'text' => __("Test", 'lang_cache'), 'class' => 'button-secondary'))
				."</div>
				<p class='api_cache_test'></p>";
			}
		}

	function admin_init()
	{
		$plugin_include_url = plugin_dir_url(__FILE__);

		mf_enqueue_script('script_cache_wp', $plugin_include_url."script_settings.js", array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'loading_animation' => apply_filters('get_loading_animation', ''),
		));
	}

	function fetch_request()
	{
		$this->http_host = (isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : "");
		$this->request_uri = strtolower($_SERVER['REQUEST_URI']);

		$this->clean_url = $this->http_host.$this->request_uri;
	}

	function admin_notices()
	{
		global $wpdb, $obj_base, $done_text, $error_text;

		if(IS_ADMINISTRATOR && $this->get_file_amount() > 0)
		{
			if(!isset($obj_base))
			{
				$obj_base = new mf_base();
			}

			do_action('load_font_awesome');

			$arr_post_types = $obj_base->get_post_types_for_metabox();
			$last_updated_manual_post_types = array_diff($arr_post_types, apply_filters('filter_last_updated_post_types', [], 'manual'));
			$last_updated_manual_post_types[] = 'wp_global_styles';
			$last_updated_manual_post_types[] = 'wp_template';
			$last_updated_manual_post_types[] = 'wp_template_part';

			$result = $wpdb->get_results("SELECT ID, post_title, post_type, post_modified FROM ".$wpdb->posts." WHERE post_type IN ('".implode("','", $last_updated_manual_post_types)."') AND post_status != 'auto-draft' ORDER BY post_modified DESC LIMIT 0, 1");

			foreach($result as $r)
			{
				$post_id_manual = $r->ID;
				$post_title_manual = esc_attr($r->post_title);
				$post_type_manual = $r->post_type;
				$post_modified_manual = $r->post_modified;

				if($post_modified_manual > DEFAULT_DATE && $post_modified_manual > $this->file_amount_first['date'])
				{
					switch($post_type_manual)
					{
						case 'wp_global_styles':
						case 'wp_template':
						case 'wp_template_part':
							$post_url = admin_url("site-editor.php");
						break;

						default:
							$post_url = ""; //admin_url("post.php?post=".$post_id_manual."&action=edit")
						break;
					}

					if($post_url != '')
					{
						$error_text = sprintf(__("The site was last updated %s and the oldest part of the cache was saved %s so you should %sclear the cache%s", 'lang_cache'), format_date($post_modified_manual)." <a href='".$post_url."'><i class='fa fa-info-circle fa-lg blue' title='".$post_title_manual." (#".$post_id_manual.", ".$post_type_manual.")'></i></a>", format_date($this->file_amount_first['date']), "<a id='notification_clear_cache_button' href='#api_cache_clear' class='api_cache_clear'>", "</a>");

						if(IS_SUPER_ADMIN && get_site_option('setting_cache_debug') == 'yes')
						{
							$error_text .= " (".$wpdb->last_query.")";
						}
					}
				}
			}

			echo get_notification();
		}
	}

	function filter_sites_table_settings($arr_settings)
	{
		$arr_settings['settings_cache'] = array(
			'setting_cache_activate' => array(
				'type' => 'bool',
				'global' => false,
				'icon' => "fas fa-tachometer-alt",
				'name' => __("Cache", 'lang_cache')." - ".__("Activate", 'lang_cache'),
			),
		);

		return $arr_settings;
	}

	function api_cache_info()
	{
		global $wpdb;

		$json_output = array(
			'success' => false,
		);

		ob_start();

		$file_amount = $file_amount_all = $this->get_file_amount();

		if(IS_SUPER_ADMIN)
		{
			$file_amount_all = $this->get_file_amount(array('path' => $this->upload_path));
		}

		if(IS_SUPER_ADMIN && is_multisite() && $file_amount_all > $file_amount)
		{
			echo sprintf(__("%d cached files for this site and %d for all sites in the network", 'lang_cache'), $file_amount, $file_amount_all);
		}

		else
		{
			if($file_amount_all > $file_amount)
			{
				echo sprintf(__("%d cached files for this site and %d in other cache folders", 'lang_cache'), $file_amount, $file_amount_all);
			}

			else
			{
				echo sprintf(__("%d cached files", 'lang_cache'), $file_amount);
			}
		}

		echo $this->get_file_dates();

		$json_output['success'] = true;
		$json_output['html'] = ob_get_clean();

		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function api_cache_clear()
	{
		global $done_text, $error_text;

		$json_output = array(
			'success' => false,
		);

		// Needs to init a new object to work properly
		$obj_cache = new mf_cache();

		$file_amount_before = $obj_cache->get_file_amount();
		$file_amount_after = $obj_cache->do_clear();

		if($file_amount_after == 0)
		{
			$done_text = __("I successfully cleared the cache for you", 'lang_cache');
		}

		else if($file_amount_after < $file_amount_before)
		{
			$error_text = sprintf(__("I cleared %d/%d files in the cache. Repeat the action until all are cleared", 'lang_cache'), ($file_amount_before - $file_amount_after), $file_amount_before);
		}

		else
		{
			$error_text = __("I could not clear the cache. Please make sure that the credentials are correct", 'lang_cache');
		}

		if($done_text != '')
		{
			$json_output['success'] = true;
		}

		$json_output['html'] = get_notification();

		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function api_cache_clear_all()
	{
		global $done_text, $error_text;

		$json_output = [];

		if(IS_SUPER_ADMIN)
		{
			// Needs to init a new object to work properly
			$obj_cache = new mf_cache();

			$file_amount_before = $obj_cache->get_file_amount(array('path' => $obj_cache->upload_path));
			$file_amount_after = $obj_cache->do_clear(array('path' => $obj_cache->upload_path));

			if($file_amount_after == 0)
			{
				$done_text = __("I successfully cleared the cache on all sites for you", 'lang_cache');
			}

			else if($file_amount_after < $file_amount_before)
			{
				$error_text = sprintf(__("I cleared %d/%d files in the cache. Repeat the action until all are cleared", 'lang_cache'), ($file_amount_before - $file_amount_after), $file_amount_before);
			}

			else
			{
				$error_text = __("I could not clear the cache on all sites. Please make sure that the credentials are correct", 'lang_cache');
			}
		}

		else
		{
			$error_text = __("You do not have the correct rights to perform this action", 'lang_cache');
		}

		if($done_text != '')
		{
			$json_output['success'] = true;
		}

		$json_output['html'] = get_notification();

		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function api_cache_test()
	{
		global $done_text, $error_text;

		$json_output = array(
			'success' => false,
		);

		$site_url = get_site_url();

		list($content, $headers) = get_url_content(array('url' => $site_url, 'catch_head' => true));
		$time_1st = $headers['total_time'];

		if(preg_match("/\<\!\-\- Dynamic /i", $content))
		{
			list($content, $headers) = get_url_content(array('url' => $site_url, 'catch_head' => true));
			$time_2nd = $headers['total_time'];
		}

		if(!preg_match("/\<\!\-\- Dynamic /i", $content)) //preg_match("/\<\!\-\- Compressed /i", $content)
		{
			if(isset($time_2nd))
			{
				$done_text = sprintf(__("The cache was successfully tested. The site was loaded in %ss the first time and then again cached in %ss", 'lang_cache'), mf_format_number($time_1st, 1), mf_format_number($time_2nd, 2));
			}

			else
			{
				$done_text = sprintf(__("The cache was successfully tested. The site was loaded cached in %ss", 'lang_cache'), mf_format_number($time_1st, 2));
			}
		}

		else
		{
			$error_text = __("Something is not working as it should. Let an admin have a look and fix any issues with it", 'lang_cache');
		}

		if($done_text != '')
		{
			$json_output['success'] = true;
		}

		$json_output['html'] = get_notification();

		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function parse_file_address($data = [])
	{
		if(!isset($data['file_name'])){		$data['file_name'] = "index";}
		if(!isset($data['ignore_post'])){	$data['ignore_post'] = false;}

		if($this->file_name_xtra == '' && $data['ignore_post'] == false && count($_POST) > 0)
		{
			$this->file_name_xtra .= "_".md5(var_export($_POST, true));
		}

		$this->dir2create = strtolower($this->upload_path.trim($this->clean_url, "/"));

		if(strlen($this->dir2create) <= 256)
		{
			$this->file_address = $this->dir2create."/".$data['file_name'].$this->file_name_xtra.".".$this->file_suffix;
		}

		else
		{
			$this->file_address = '';
		}
	}

	function is_password_protected()
	{
		global $post;

		if(isset($post->post_password) && $post->post_password != '')
		{
			return 'password';
		}

		else
		{
			return apply_filters('filter_is_password_protected', '', array('post_id' => (isset($post->ID) ? $post->ID : 0), 'check_login' => false, 'type' => 'text'));
		}
	}

	function compress_html($in)
	{
		$out = $in;

		$exclude = $include = [];

		$exclude[] = '/<!--.*?-->/s';						$include[] = ''; // Comments in HTML
		$exclude[] = '/>(\n|\r|\t|\r\n|  |	)+/';			$include[] = '>'; // After a tag
		//$exclude[] = '/(\n|\r|\t|\r\n|  |	)+</';			$include[] = '<'; // Before a tag // This has an error and will remove some scripts/styles

		// Some CSS/JS are still in the HTML document
		$exclude[] = '/(\s)\/\/[^\n]*/';					$include[] = ''; // Comments in CSS/JS
		$exclude[] = '/\;(\n|\r|\t|\r\n|  |	)+/';			$include[] = ';'; // After ; in CSS/JS
		$exclude[] = '/\}(\n|\r|\t|\r\n|  |	)+/';			$include[] = '}'; // After } in CSS/JS
		$exclude[] = '/(\n|\r|\t|\r\n|  |	)+\}/';			$include[] = '}'; // Before } in CSS/JS
		$exclude[] = '/\{(\n|\r|\t|\r\n|  |	)+/';			$include[] = '{'; // After { in CSS/JS
		$exclude[] = '/(\n|\r|\t|\r\n|  |	)+\{/';			$include[] = '{'; // Before { in CSS/JS
		$exclude[] = '/\,(\n|\r|\t|\r\n|  |	)+/';			$include[] = ','; // After , in JS

		$out = preg_replace($exclude, $include, $out);

		// If content is empty at this stage something has gone wrong and should be reversed
		if(empty($out))
		{
			$out = $in;
		}

		else
		{
			if(get_site_option('setting_cache_debug') == 'yes')
			{
				$out .= "<!-- Cache Compressed: ".current_time('mysql')." -->";
			}
		}

		return $out;
	}

	function get_cache()
	{
		$this->create_access_log(array('type' => 'get'));

		$out = get_file_content(array('file' => $this->file_address));

		if(get_site_option('setting_cache_debug') == 'yes')
		{
			$cached_datetime = date("Y-m-d H:i:s", filemtime($this->file_address));

			switch($this->file_suffix)
			{
				case 'html':
					$out .= "<!-- File Cached: ".$cached_datetime." -->";
				break;

				case 'json':
					$arr_json = json_decode($out, true);
					$arr_json['cached'] = $cached_datetime;
					$arr_json['cached_file'] = $this->file_address;
					$out = json_encode($arr_json);
				break;
			}
		}

		return $out;
	}

	function get_or_set_file_content($data = [])
	{
		if(!isset($data['suffix'])){			$data['suffix'] = 'html';}
		if(!isset($data['file_name_xtra'])){	$data['file_name_xtra'] = "";}

		$this->file_suffix = $data['suffix'];
		$this->file_name_xtra = ($data['file_name_xtra'] != '' ? "_".$data['file_name_xtra'] : '');

		$this->parse_file_address();

		if($this->file_address != '' && strlen($this->file_address) <= 255)
		{
			if($this->is_cache_active())
			{
				// We can never allow getting a previous cache if there is a POST present, this would mess up actions like login that is supposed to do something with the POST variables
				if(count($_POST) == 0 && file_exists(realpath($this->file_address)) && filesize($this->file_address) > 0)
				{
					$out = $this->get_cache();

					if(get_site_option('setting_cache_debug') == 'yes')
					{
						$out .= "<!-- Cache Tested: ".current_time('mysql')." -->";
					}

					echo $out;
					exit;
				}

				else
				{
					ob_start(array($this, 'set_cache'));
				}
			}
		}

		else if(get_site_option('setting_cache_debug') == 'yes')
		{
			echo "<!-- No Cache Address: ".current_time('mysql')." -->";
		}
	}

	function is_url_allowed($url)
	{
		foreach($this->get_ignore() as $arr_ignore)
		{
			if(strpos($url, $arr_ignore['rule']) !== false || strpos($url."/", $arr_ignore['rule']) !== false)
			{
				$this->create_access_log(array('type' => 'ignore_'.$arr_ignore['log_level']));

				/*if(get_site_option('setting_cache_debug') == 'yes')
				{
					do_log(__FUNCTION__.": Ignored ".$this->dir2create." because ".var_export($arr_ignore, true));
				}*/

				return false;
			}
		}

		return true;
	}

	function wp_default_scripts(&$scripts)
	{
		if(isset($scripts->registered['jquery']))
		{
			$script = $scripts->registered['jquery'];

			if($script->deps)
			{
				$script->deps = array_diff($script->deps, array('jquery-migrate'));
			}
		}
	}

	function style_loader_tag($tag)
	{
		if($this->is_cache_active())
		{
			$tag = str_replace("  ", " ", $tag);
			$tag = str_replace(" />", ">", $tag);
			$tag = str_replace(" type='text/css'", "", $tag);
			$tag = str_replace(' type="text/css"', "", $tag);
		}

		return $tag;
	}

	function script_loader_tag($tag)
	{
		if($this->is_cache_active())
		{
			$tag = str_replace(" src=", " defer src=", $tag);
			$tag = str_replace(" type='text/javascript'", "", $tag);
			$tag = str_replace(' type="text/javascript"', "", $tag);
		}

		return $tag;
	}

	function recommend_config($data)
	{
		global $obj_base;

		if(!isset($data['file'])){		$data['file'] = '';}

		$update_with = "";

		if((!is_multisite() || is_main_site()) && get_option('setting_cache_activate') == 'yes')
		{
			$file_default_expires = "modification plus ".$this->default_expires_months." ".($this->default_expires_months > 1 ? "months" : "month");
			$file_page_expires = "modification plus ".$this->file_expires_hours." ".($this->file_expires_hours > 1 ? "hours" : "hour");
			$file_api_expires = "modification plus ".$this->api_expires_minutes." ".($this->api_expires_minutes > 1 ? "minutes" : "minute");

			$cache_file_path_base = str_replace(ABSPATH, "", WP_CONTENT_DIR)."/uploads/mf_cache/";
			$cache_file_path_full = $cache_file_path_base."%{SERVER_NAME}%{ENV:FILTERED_REQUEST}";

			if(!isset($obj_base))
			{
				$obj_base = new mf_base();
			}

			switch($obj_base->get_server_type())
			{
				default:
				case 'apache':
					$arr_cookies = apply_filters('filter_cache_logged_in_cookies', array('comment_author_', 'wordpress_logged_in', 'wp-postpass_')); //, 'wp-settings-time'

					$arr_file_type_default = array(
						'css' => "text/css",
						'js' => "application/javascript",
					);

					$arr_file_type_page = array(
						'html' => "text/html",
						'txt' => "text/plain",
						'xml' => "application/xml",
					);

					$arr_file_type_deflate = array(
						'json' => "application/json",
						'avif' => "image/avif",
						'gif' => "image/gif",
						'jpg' => "image/jpeg",
						'jpeg' => "image/jpeg",
						'png' => "image/png",
						'webp' => "image/webp",
						'ico' => "image/x-icon",
						'svg' => "image/svg+xml",
						'otf' => "font/otf",
						'ttf' => "font/ttf",
						'woff' => "font/woff",
						'woff2' => "font/woff2",
					);

					$arr_file_type_deflate = array_merge($arr_file_type_deflate, $arr_file_type_default);
					$arr_file_type_deflate = array_merge($arr_file_type_deflate, $arr_file_type_page);

					$update_with = "<IfModule mod_rewrite.c>\r\n"
						."	RewriteEngine On\r\n"
						."\r\n"
						."	RewriteCond %{THE_REQUEST} ^[A-Z]{3,9}\ (.*)\ HTTP/\r\n"
						."	RewriteRule ^(.*) - [E=FILTERED_REQUEST:%1]\r\n"
						."\r\n"
						."	RewriteCond %{REQUEST_URI} !^.*[^/]$\r\n"
						."	RewriteCond %{REQUEST_URI} !^.*//.*$\r\n"
						."	RewriteCond %{REQUEST_METHOD} !POST\r\n"
						."	RewriteCond %{HTTP:Cookie} !^.*(".implode("|", $arr_cookies).").*$\r\n"
						."	RewriteCond %{DOCUMENT_ROOT}/".$cache_file_path_full."index.html -f\r\n"
						."	RewriteRule ^(.*) '".$cache_file_path_full."index.html' [L]\r\n"
						."\r\n"
						."	RewriteCond %{REQUEST_URI} !^.*[^/]$\r\n"
						."	RewriteCond %{REQUEST_URI} !^.*//.*$\r\n"
						."	RewriteCond %{REQUEST_METHOD} !POST\r\n"
						."	RewriteCond %{HTTP:Cookie} !^.*(".implode("|", $arr_cookies).").*$\r\n"
						."	RewriteCond %{DOCUMENT_ROOT}/".$cache_file_path_full."index.json -f\r\n"
						."	RewriteRule ^(.*) '".$cache_file_path_full."index.json' [L]\r\n"
					."</IfModule>\r\n"
					."\r\n"
					."<IfModule mod_expires.c>\r\n"
						."	ExpiresActive On\r\n"
						."	ExpiresDefault '".$file_default_expires."'\r\n";

						foreach($arr_file_type_default as $file_suffix => $file_type)
						{
							$update_with .= "	ExpiresByType ".$file_type." '".$file_default_expires."'\r\n";
						}

						foreach($arr_file_type_page as $file_suffix => $file_type)
						{
							$update_with .= "	ExpiresByType ".$file_type." '".$file_page_expires."'\r\n";
						}

						$update_with .= "	ExpiresByType application/json '".$file_api_expires."'\r\n"
					."</IfModule>\r\n"
					."\r\n"

					."<IfModule mod_filter.c>\r\n"
						."	<IfModule mod_deflate.c>\r\n";

							foreach($arr_file_type_deflate as $file_suffix => $file_type)
							{
								$update_with .= "		AddOutputFilterByType DEFLATE ".$file_type."\r\n";
							}

						$update_with .= "	</Ifmodule>\r\n"
					."</Ifmodule>\r\n"
					."\r\n"

					."<IfModule mod_headers.c>\r\n"
						."	<FilesMatch '\.(css|js|avif|gif|ico|jpg|jpeg|png|svg|webp|otf|ttf|woff|woff2)$'>\r\n"
						."		Header set Cache-Control 'max-age=".(MONTH_IN_SECONDS * $this->default_expires_months)."'\r\n"
						."	</FilesMatch>\r\n"
						."	<FilesMatch '\.(html|xml)$'>\r\n"
						."		Header set Cache-Control 'max-age=".(HOUR_IN_SECONDS * $this->file_expires_hours)."'\r\n"
						."	</FilesMatch>\r\n"
					."</IfModule>";
				break;

				case 'nginx':
					$update_with = "";
				break;
			}
		}

		$data['html'] .= $obj_base->update_config(array(
			'plugin_name' => "MF Cache",
			'file' => $data['file'],
			'update_with' => $update_with,
			'auto_update' => true,
		));

		return $data;
	}

	function clear_page_cache($post_id, $post_name = "", $debug = false)
	{
		if($post_name == '')
		{
			$post_name = get_post_field('post_name', $post_id);
		}

		if($post_name != '')
		{
			$dir_path = $this->upload_path.$this->site_url_clean."/".$post_name;

			$this->do_clear(array('path' => $dir_path));

			if($debug == true)
			{
				do_log(__FUNCTION__.": ".$dir_path." (Backtrace: ".var_export(debug_backtrace(), true).")");
			}
		}
	}

	function post_updated($post_id, $post_after, $post_before)
	{
		global $obj_base;

		if(!isset($obj_base))
		{
			$obj_base = new mf_base();
		}

		if(in_array($post_after->post_type, $obj_base->get_post_types_for_metabox()))
		{
			unset($post_before->post_modified);
			unset($post_before->post_modified_gmt);

			unset($post_after->post_modified);
			unset($post_after->post_modified_gmt);

			if($post_after != $post_before)
			{
				do_action('clear_page_cache', $post_before->ID, $post_before->post_name);
			}
		}

		/*else
		{
			do_log(__FUNCTION__." - Not in allowed: ".$post_after->post_type." != ".var_export($obj_base->get_post_types_for_metabox(), true));
		}*/
	}
}