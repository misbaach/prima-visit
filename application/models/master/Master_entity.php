<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Master_model $master_model
 */
abstract class Master_entity extends MY_Model {

	const KEY        = '';
	const PERMISSION = '';
	const MENU       = '';
	const TABLE = '';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('master_model');
	}

	/**
	 * @param array|NULL $region
	 */
	abstract protected function _page($region);
	/** @return array */
	abstract public function fields();
	/** @return array */
	abstract public function rows($region);
	abstract public function save($id, array $input);
	/** @return array */
	abstract public function export($region);

	public function page($region)
	{
		$defaults = array('filters' => array(), 'stats' => array(), 'wide' => FALSE, 'note' => NULL, 'key' => static::KEY, 'menu' => static::MENU);
		return array_merge($defaults, $this->_page($region), array('fields' => $this->fields(), 'rows' => $this->rows($region)));
	}

	/** @param array $input isian yang akan divalidasi (dipakai entitas yang aturannya bergantung isian lain) */
	public function rules($id, array $input = array())
	{
		$rules = array();
		foreach ($this->fields() as $field){
			if ($field['type'] === 'switch' || ( ! empty($field['create_only']) && $id)) continue;
			$rules[$field['name'].($field['type'] === 'checkboxes' ? '[]' : '')] = array($field['label'], $field['rules']);
		}
		return $rules;
	}

	public function ensure_exists($id)
	{
		if ($id && ! $this->master_model->exists(static::TABLE, $id)) throw new Domain_exception('Data tidak ditemukan.', array(), array(), 404);
	}

	/** @return string */
	public function delete($id)
	{
		if ( ! $this->master_model->exists(static::TABLE, $id)) throw new Domain_exception('Data tidak ditemukan.', array(), array(), 404);
		$blocker = $this->master_model->delete_blocker(static::TABLE, $id);
		if ($blocker) throw new Domain_exception($blocker, array(), array(), 409);
		$this->master_model->delete(static::TABLE, $id);
		return 'Data dihapus.';
	}

	/** @param array $field */
	protected function _ensure_unique(array $field, $id, $message)
	{
		if ($this->master_model->is_taken(static::TABLE, $field, $id)) throw new Domain_exception($message, array(key($field) => $message));
	}

	protected function _status_label($active)
	{
		return $active ? 'Aktif' : 'Nonaktif';
	}

	protected function _status_filter()
	{
		return array('key' => 'status', 'label' => 'Semua status', 'options' => array('Aktif', 'Nonaktif'));
	}

	protected function _city_filter()
	{
		return array('key' => 'kota', 'label' => 'Semua kota', 'options' => array_column($this->master_model->cities(), 'nama_kota'));
	}
}
