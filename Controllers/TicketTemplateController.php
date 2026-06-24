<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\TicketTemplate;
use App\Models\TicketElement;

class TicketTemplateController extends Controller
{
    private TicketTemplate $templateModel;
    private TicketElement $elementModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->templateModel = new TicketTemplate($this->db);
        $this->elementModel = new TicketElement($this->db);
    }

    /**
     * Listar plantillas de la empresa
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }
        $templates = $this->templateModel->getByCompany($user['company_id']);
        $this->success($templates, 'Plantillas listadas correctamente');
    }

    /**
     * Obtener una plantilla con sus elementos
     */
    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }
        $template = $this->templateModel->find($id);
        if (!$template || $template['company_id'] != $user['company_id']) {
            $this->error('Plantilla no encontrada', 404);
        }
        $elements = $this->elementModel->getByTemplate($id);
        $template['elements'] = $elements;
        $this->success($template, 'Plantilla encontrada');
    }

    /**
     * Crear una nueva plantilla
     */
    public function store(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();
        $this->db->beginTransaction();

        try {
            $templateId = $this->templateModel->create([
                'company_id' => $user['company_id'],
                'name' => $data['name'] ?? 'Plantilla sin nombre',
                'is_active' => $data['is_active'] ?? 0,
                'layout_config' => json_encode($data['layout'] ?? [])
            ]);

            if (isset($data['elements']) && is_array($data['elements'])) {
                foreach ($data['elements'] as $element) {
                    $this->elementModel->create([
                        'template_id' => $templateId,
                        'type' => $element['type'],
                        'config' => json_encode($element['config'])
                    ]);
                }
            }

            $this->db->commit();
            $template = $this->templateModel->find($templateId);
            $this->success($template, 'Plantilla creada correctamente', 201);
        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al crear la plantilla: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Actualizar plantilla existente
     */
    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }
        $template = $this->templateModel->find($id);
        if (!$template || $template['company_id'] != $user['company_id']) {
            $this->error('Plantilla no encontrada', 404);
        }

        $data = $this->input();
        $this->db->beginTransaction();

        try {
            $this->templateModel->update($id, [
                'name' => $data['name'] ?? $template['name'],
                'is_active' => $data['is_active'] ?? $template['is_active'],
                'layout_config' => json_encode($data['layout'] ?? json_decode($template['layout_config'], true))
            ]);

            // Eliminar elementos antiguos y crear nuevos
            $this->db->delete("DELETE FROM ticket_elements WHERE template_id = ?", [$id]);
            if (isset($data['elements']) && is_array($data['elements'])) {
                foreach ($data['elements'] as $element) {
                    $this->elementModel->create([
                        'template_id' => $id,
                        'type' => $element['type'],
                        'config' => json_encode($element['config'])
                    ]);
                }
            }

            $this->db->commit();
            $updated = $this->templateModel->find($id);
            $this->success($updated, 'Plantilla actualizada correctamente');
        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al actualizar la plantilla: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Eliminar plantilla
     */
    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }
        $template = $this->templateModel->find($id);
        if (!$template || $template['company_id'] != $user['company_id']) {
            $this->error('Plantilla no encontrada', 404);
        }
        $this->db->beginTransaction();
        try {
            $this->db->delete("DELETE FROM ticket_elements WHERE template_id = ?", [$id]);
            $this->templateModel->delete($id);
            $this->db->commit();
            $this->success(null, 'Plantilla eliminada correctamente');
        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al eliminar la plantilla: ' . $e->getMessage(), 500);
        }
    }
}