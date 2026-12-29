<?php
$userRoleModal = strtolower($authUser['role'] ?? '');
$userDeptModal = strtolower($authUser['department_name'] ?? '');
$canViewSalaryModal = in_array($userRoleModal, ['super_admin', 'admin', 'hr']) || (stripos($userDeptModal, 'hr') !== false) || (!empty($authUser['can_manage_hr']) && $userRoleModal !== 'hod');
?>
    <!-- MODAL: ASSIGN NEW TASK -->
    <div id="assign-task-modal" class="modal-overlay">
        <div class="modal-card modal-card-lg" style="max-width: 620px; border-radius: 16px; overflow: hidden;">
            <div class="modal-header" style="padding: 16px 20px; background: var(--bg-card-elevated); border-bottom: 1px solid var(--border-color);">
                <div style="display: flex; align-items: center; gap: 11px;">
                    <div style="width: 38px; height: 38px; border-radius: 10px; background: rgba(16, 185, 129, 0.14); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 19px; flex-shrink: 0;">🎯</div>
                    <div>
                        <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: var(--text-main); line-height: 1.2;">Assign Task</h3>
                        <p style="font-size: 11.5px; color: var(--text-muted); margin: 2px 0 0 0;">Dispatch directly to staff with instant portal &amp; WhatsApp alert.</p>
                    </div>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('assign-task-modal')">✕</button>
            </div>
            <form id="assign-task-form" onsubmit="handleCreateTaskSubmit(event)">
                <div class="modal-body" style="padding: 18px 20px; gap: 14px;">

                    <!-- Row 1: Employee Picker + Task Start Date & Time -->
                    <style>
                        .assign-task-top-row { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); gap: 12px; align-items: start; }
                        @media (max-width: 600px) { .assign-task-top-row { grid-template-columns: 1fr; } }
                    </style>
                    <div class="assign-task-top-row">
                        <!-- Assign to Employee -->
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label" style="font-size: 11px; font-weight: 800; letter-spacing: 0.03em; margin-bottom: 5px;">ASSIGN TO EMPLOYEE *</label>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div id="assign-task-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0;">👤</div>
                                <div class="searchable-dropdown-wrapper" id="assign-task-emp-search-wrapper" style="position: relative; flex: 1; min-width: 0;">
                                    <button type="button" id="assign-task-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13px; padding: 0 11px; height: 38px; width: 100%; border-color: var(--primary); background: var(--bg-card); cursor: pointer; border-radius: 9px; display: flex; align-items: center; justify-content: space-between; gap: 6px; text-align: left;" onclick="toggleAssignTaskEmpDropdown()">
                                        <span id="assign-task-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                        <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▼</span>
                                    </button>
                                    <input type="hidden" id="assign-task-emp-select" value="" required>

                                    <!-- Floating Search Dropdown Menu -->
                                    <div id="assign-task-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; min-width: 260px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1050; padding: 8px; text-align: left;">
                                        <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                            <input type="text" id="assign-task-emp-search-input" class="input-control" placeholder="🔍 Name, code (DP1114), dept..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterAssignTaskEmpDropdown(this.value)" autocomplete="off">
                                        </div>
                                        <div id="assign-task-emp-dropdown-list" style="max-height: 210px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;">
                                            <!-- Populated dynamically -->
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Task Start Date & Time (Auto-fills current date & time, editable manually or via quick pills) -->
                        <div class="form-group" style="margin: 0;">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 5px;">
                                <label for="assign-task-start-date" class="form-label" style="font-size: 11px; font-weight: 800; letter-spacing: 0.03em; margin: 0;">START DATE &amp; TIME *</label>
                                <div style="display: inline-flex; gap: 4px;">
                                    <button type="button" onclick="setAssignTaskStartDate(0)" style="padding: 1px 6px; border-radius: 5px; border: 1px solid rgba(16, 185, 129, 0.35); background: rgba(16, 185, 129, 0.1); color: #059669; font-size: 10px; font-weight: 700; cursor: pointer;">Now</button>
                                    <button type="button" onclick="setAssignTaskStartDate(1)" style="padding: 1px 6px; border-radius: 5px; border: 1px solid var(--border-color); background: var(--bg-card); color: var(--text-muted); font-size: 10px; font-weight: 700; cursor: pointer;" title="Tomorrow at 10:00 AM">Tomorrow</button>
                                </div>
                            </div>
                            <input type="datetime-local" id="assign-task-start-date" class="input-control" value="<?= date('Y-m-d\TH:i') ?>" required style="height: 38px; padding: 0 9px; font-size: 12.5px; font-weight: 700; border-radius: 9px; width: 100%;">
                        </div>
                    </div>

                    <!-- Row 2: Task Title -->
                    <div class="form-group" style="margin: 0;">
                        <label for="assign-task-title" class="form-label" style="font-size: 11px; font-weight: 800; letter-spacing: 0.03em; margin-bottom: 5px;">TASK TITLE *</label>
                        <input type="text" id="assign-task-title" class="input-control" placeholder="e.g. Create 10 Reels on Breaking News" required style="height: 40px; font-size: 13.5px; font-weight: 600; border-radius: 9px;">
                    </div>

                    <!-- Row 3: Instructions -->
                    <div class="form-group" style="margin: 0;">
                        <label for="assign-task-desc" class="form-label" style="font-size: 11px; font-weight: 800; letter-spacing: 0.03em; margin-bottom: 5px;">INSTRUCTIONS / NOTES</label>
                        <textarea id="assign-task-desc" class="form-textarea" placeholder="Specific guidelines, format, or deliverables..." rows="3" style="border-radius: 9px; font-size: 13px; resize: vertical;"></textarea>
                    </div>

                    <!-- Row 4: Path / Link -->
                    <div class="form-group" style="margin: 0;">
                        <label for="assign-task-link" class="form-label" style="font-size: 11px; font-weight: 800; letter-spacing: 0.03em; margin-bottom: 5px;">PATH / LINK <span style="font-weight: 500; opacity: 0.7; text-transform: none;">(optional — folder or URL)</span></label>
                        <div style="position: relative; display: flex; align-items: center; width: 100%;">
                            <span style="position: absolute; left: 11px; font-size: 13px; opacity: 0.7; pointer-events: none;">🔗</span>
                            <input type="text" id="assign-task-link" class="input-control" placeholder="D:\Footage\Episode 10 or https://..." oninput="this.value = this.value.replace(/^[&quot;']+|[&quot;']+$/g, '').trim()" style="width: 100%; padding-left: 32px; height: 38px; border-radius: 9px; font-family: 'JetBrains Mono', monospace; font-size: 12px;">
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="padding: 13px 20px; background: var(--bg-card-elevated); border-top: 1px solid var(--border-color); gap: 8px;">
                    <button type="button" class="btn btn-outline" onclick="closeModal('assign-task-modal')" style="border-radius: 9px; padding: 8px 16px;">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="font-weight: 700; padding: 8px 20px; border-radius: 9px;">🚀 Assign Task</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: HOD WHATSAPP & AI SETTINGS -->
    <div id="hod-whatsapp-modal" class="modal-overlay">
        <style>
            #hod-whatsapp-modal .hwa-card {
                width: 100%;
                max-width: 600px;
                max-height: calc(100dvh - 28px);
                display: flex;
                flex-direction: column;
                border-radius: 16px;
                overflow: hidden;
            }
            #hod-whatsapp-modal .hwa-form {
                display: flex;
                flex-direction: column;
                flex: 1;
                min-height: 0;
                overflow: hidden;
            }
            #hod-whatsapp-modal .hwa-body {
                padding: 16px 20px;
                display: flex;
                flex-direction: column;
                gap: 13px;
                overflow-y: auto;
                overflow-x: hidden;
                flex: 1;
                min-height: 0;
                scrollbar-width: thin;
            }
            #hod-whatsapp-modal .hwa-section {
                padding: 13px 14px;
                background: var(--bg-card-elevated);
                border: 1px solid var(--border-color);
                border-radius: 12px;
                display: flex;
                flex-direction: column;
                gap: 10px;
                min-width: 0;
            }
            #hod-whatsapp-modal .hwa-sec-title {
                font-size: 11.5px;
                font-weight: 800;
                color: #059669;
                letter-spacing: 0.03em;
                text-transform: uppercase;
                display: flex;
                align-items: center;
                gap: 6px;
            }
            #hod-whatsapp-modal .hwa-grid-2 {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                gap: 10px;
            }
            #hod-whatsapp-modal .hwa-field {
                margin: 0;
                min-width: 0;
            }
            #hod-whatsapp-modal .hwa-field .form-label {
                font-size: 10.5px;
                font-weight: 800;
                letter-spacing: 0.03em;
                margin-bottom: 4px;
                display: block;
            }
            #hod-whatsapp-modal .hwa-field .input-control {
                width: 100%;
                min-width: 0;
                box-sizing: border-box;
                height: 36px;
                padding: 0 10px;
                border-radius: 8px;
                font-size: 12.5px;
            }
            #hod-whatsapp-modal .hwa-inline-row {
                display: flex;
                align-items: center;
                gap: 8px;
                min-width: 0;
            }
            #hod-whatsapp-modal .hwa-test-row {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto;
                gap: 8px;
                align-items: end;
            }
            #hod-whatsapp-modal .hwa-footer {
                padding: 13px 20px;
                background: var(--bg-card-elevated);
                border-top: 1px solid var(--border-color);
                display: flex;
                align-items: center;
                justify-content: flex-end;
                gap: 8px;
                flex-shrink: 0;
            }
            @media (max-width: 560px) {
                #hod-whatsapp-modal {
                    padding: 10px !important;
                    align-items: center !important;
                }
                #hod-whatsapp-modal .hwa-card {
                    max-height: calc(100dvh - 20px);
                    border-radius: 14px;
                }
                #hod-whatsapp-modal .hwa-body {
                    padding: 12px;
                    gap: 11px;
                }
                #hod-whatsapp-modal .hwa-section {
                    padding: 11px 12px;
                }
                #hod-whatsapp-modal .hwa-grid-2,
                #hod-whatsapp-modal .hwa-test-row {
                    grid-template-columns: minmax(0, 1fr);
                    gap: 9px;
                }
                #hod-whatsapp-modal #hod-wa-test-btn {
                    width: 100%;
                    justify-content: center;
                }
                #hod-whatsapp-modal .hwa-footer {
                    padding: 11px 12px;
                }
                #hod-whatsapp-modal .hwa-footer .btn-primary {
                    flex: 1;
                }
            }
        </style>
        <div class="modal-card hwa-card">
            <div class="modal-header" style="padding: 14px 18px; background: var(--bg-card-elevated); border-bottom: 1px solid var(--border-color); flex-shrink: 0;">
                <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                    <div style="width: 36px; height: 36px; border-radius: 10px; background: rgba(16, 185, 129, 0.14); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">💬</div>
                    <div style="min-width: 0;">
                        <h3 style="margin: 0; font-size: 15.5px; font-weight: 800; color: var(--text-main); line-height: 1.2;">WhatsApp &amp; AI Gateway</h3>
                        <p style="margin: 2px 0 0 0; font-size: 11.5px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">OrbitSend task alerts &amp; AI vision config</p>
                    </div>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('hod-whatsapp-modal')">✕</button>
            </div>
            <form id="hod-whatsapp-form" class="hwa-form" autocomplete="off" onsubmit="handleHodWhatsAppSettingsSubmit(event)">
                <div class="modal-body hwa-body">
                    <!-- Section 1: OrbitSend WhatsApp Credentials -->
                    <div class="hwa-section">
                        <div class="hwa-sec-title"><span>📡</span> OrbitSend Gateway</div>
                        <div class="form-group hwa-field">
                            <label for="hod-wa-api-url" class="form-label">API URL</label>
                            <input type="text" id="hod-wa-api-url" class="input-control" value="https://app.orbitsend.com/api/send/whatsapp" style="font-family: monospace; font-size: 11.5px;" autocomplete="off">
                        </div>
                        <div class="hwa-grid-2">
                            <div class="form-group hwa-field">
                                <label for="hod-wa-api-secret" class="form-label">SECRET KEY *</label>
                                <input type="password" id="hod-wa-api-secret" class="input-control" placeholder="OrbitSend Secret Key" style="font-family: monospace;" autocomplete="off">
                            </div>
                            <div class="form-group hwa-field">
                                <label for="hod-wa-unique-id" class="form-label">ACCOUNT / UNIQUE ID *</label>
                                <input type="text" id="hod-wa-unique-id" class="input-control" placeholder="e.g. 1784542798c74d..." style="font-family: monospace;">
                            </div>
                        </div>
                        <label for="hod-wa-auto-send" style="display: flex; align-items: center; justify-content: space-between; gap: 10px; background: var(--bg-card); padding: 9px 11px; border-radius: 8px; border: 1px solid var(--border-color); cursor: pointer; margin: 0;">
                            <span style="font-size: 12px; font-weight: 700; color: var(--text-main); line-height: 1.3;">⚡ Auto-send WhatsApp on new tasks</span>
                            <input type="checkbox" id="hod-wa-auto-send" checked style="width: 17px; height: 17px; cursor: pointer; accent-color: var(--primary); flex-shrink: 0;">
                        </label>
                    </div>

                    <!-- Section 2: AI Vision & Text Parsing -->
                    <div class="hwa-section">
                        <div class="hwa-sec-title"><span>✨</span> AI Vision (Task Scanner)</div>
                        <div class="hwa-grid-2">
                            <div class="form-group hwa-field">
                                <label for="hod-ai-provider" class="form-label">AI PROVIDER</label>
                                <select id="hod-ai-provider" class="input-control">
                                    <option value="auto">Auto Detect (Gemini / OpenAI)</option>
                                    <option value="gemini">Google Gemini Flash</option>
                                    <option value="openai">OpenAI GPT-4o-mini</option>
                                </select>
                            </div>
                            <div class="form-group hwa-field">
                                <label for="hod-ai-api-key" class="form-label">AI API KEY</label>
                                <input type="password" id="hod-ai-api-key" class="input-control" placeholder="Optional (uses company key)" style="font-family: monospace;" autocomplete="off">
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Connection Test & Webhook URL -->
                    <div class="hwa-section">
                        <div class="hwa-sec-title"><span>🧪</span> Webhook &amp; Connection Test</div>
                        <div class="form-group hwa-field">
                            <label for="hod-wa-webhook-url" class="form-label">ORBITSEND WEBHOOK URL <span style="font-weight: 500; opacity: 0.7; text-transform: none;">(optional)</span></label>
                            <div class="hwa-inline-row">
                                <input type="text" id="hod-wa-webhook-url" class="input-control" readonly style="flex: 1; min-width: 0; font-family: monospace; font-size: 11px; background: var(--bg-card);">
                                <button type="button" class="btn btn-outline" onclick="copyHodWebhookUrl()" style="height: 36px; padding: 0 11px; border-radius: 8px; white-space: nowrap; font-size: 11.5px; font-weight: 700; flex-shrink: 0;">📋 Copy</button>
                            </div>
                        </div>
                        <div class="hwa-test-row">
                            <div class="form-group hwa-field">
                                <label for="hod-wa-test-phone" class="form-label">TEST PHONE NUMBER</label>
                                <input type="text" id="hod-wa-test-phone" class="input-control" placeholder="e.g. 03001234567">
                            </div>
                            <button type="button" class="btn btn-outline" id="hod-wa-test-btn" onclick="testHodWhatsAppConnection()" style="height: 36px; padding: 0 13px; border-radius: 8px; font-weight: 700; font-size: 12px; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;">
                                📱 Send Test
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer hwa-footer">
                    <button type="button" class="btn btn-outline" style="border-radius: 9px; padding: 8px 15px;" onclick="closeModal('hod-whatsapp-modal')">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="border-radius: 9px; font-weight: 700; padding: 8px 18px;">💾 Save Settings</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: EDIT ASSIGNED TASK -->
    <div id="edit-task-modal" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-header">
                <h3>✏️ Edit Assigned Task</h3>
                <button type="button" class="btn-modal-close" onclick="closeModal('edit-task-modal')">✕</button>
            </div>
            <form id="edit-task-form" onsubmit="handleEditTaskSubmit(event)">
                <input type="hidden" id="edit-task-id">
                <div class="modal-body">
                    <!-- Assign to Employee (Searchable with Avatar like Dashboard) -->
                    <div class="form-group">
                        <label class="form-label">Assign To Employee *</label>
                        <div style="display: flex; align-items: center; gap: 10px; margin-top: 4px;">
                            <div id="edit-task-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 16px;">👤</div>
                            <div class="searchable-dropdown-wrapper" id="edit-task-emp-search-wrapper" style="position: relative; flex: 1;">
                                <button type="button" id="edit-task-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13.5px; padding: 8px 12px; width: 100%; border-color: var(--primary); background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleEditTaskEmpDropdown()">
                                    <span id="edit-task-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                    <span style="font-size: 10px; color: var(--text-muted);">▼</span>
                                </button>
                                <input type="hidden" id="edit-task-emp-select" value="" required>

                                <!-- Floating Search Dropdown Menu -->
                                <div id="edit-task-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1050; padding: 8px; text-align: left;">
                                    <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                        <input type="text" id="edit-task-emp-search-input" class="input-control" placeholder="🔍 Search employee by name, team..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterEditTaskEmpDropdown(this.value)" autocomplete="off">
                                    </div>
                                    <div id="edit-task-emp-dropdown-list" style="max-height: 200px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;">
                                        <!-- Populated dynamically -->
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Task Title / Output Name *</label>
                        <input type="text" id="edit-task-title" class="input-control" placeholder="e.g. Create 10 Reels on Breaking News" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Instructions / Description</label>
                        <textarea id="edit-task-desc" class="form-textarea" placeholder="Specific guidelines, format, or tags..." rows="3"></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Path / Link (Local Folder or Web URL)</label>
                        <input type="text" id="edit-task-link" class="input-control" placeholder="e.g. C:\xampp\htdocs\Worksheet or https://drive.google.com/..." oninput="this.value = this.value.replace(/^[&quot;']+|[&quot;']+$/g, '').trim()" style="font-family: 'JetBrains Mono', monospace; font-size: 12.5px;">
                    </div>

                    <div style="display: grid; grid-template-columns: 1.35fr 1fr; gap: 12px;">
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label">Start Date &amp; Time</label>
                            <input type="datetime-local" id="edit-task-start-date" class="input-control" style="padding: 7px 9px; font-weight: 700; font-size: 12.5px;">
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label">Status</label>
                            <select id="edit-task-status" class="input-control" style="padding: 7px 12px; font-weight: 600;">
                                <option value="pending">⏳ Pending</option>
                                <option value="in_progress">⚡ In Progress</option>
                                <option value="completed">✅ Completed</option>
                            </select>
                        </div>
                    </div>

                    <!-- Timestamps Log Display -->
                    <div style="margin-top: 10px; padding: 12px 14px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); font-size: 12px; display: flex; flex-direction: column; gap: 6px;">
                        <div style="display: flex; align-items: center; justify-content: space-between;">
                            <span style="color: var(--text-muted); font-weight: 600;">📅 Assigned Date & Time:</span>
                            <span id="edit-task-created-at-display" style="font-weight: 700; color: var(--text-main); font-family: 'JetBrains Mono', monospace;">—</span>
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between;">
                            <span style="color: var(--text-muted); font-weight: 600;">🏁 Completed Date & Time:</span>
                            <span id="edit-task-completed-at-display" style="font-weight: 700; color: #10b981; font-family: 'JetBrains Mono', monospace;">— Not Completed</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('edit-task-modal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Task Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: VIEW FULL TASK DETAILS -->
    <div id="view-task-modal" class="modal-overlay">
        <style>
            #view-task-modal .vtm-card {
                width: 100%;
                max-width: 540px;
                max-height: calc(100dvh - 28px);
                display: flex;
                flex-direction: column;
                border-radius: 16px;
                overflow: hidden;
            }
            #view-task-modal .vtm-body {
                padding: 16px 20px;
                display: flex;
                flex-direction: column;
                gap: 13px;
                overflow-y: auto;
                overflow-x: hidden;
                flex: 1;
                min-height: 0;
                scrollbar-width: thin;
            }
            #view-task-modal .vtm-lbl {
                font-size: 10.5px;
                font-weight: 800;
                color: var(--text-muted);
                text-transform: uppercase;
                letter-spacing: 0.04em;
                margin-bottom: 4px;
            }
            #view-task-modal .vtm-meta-card {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 11px 13px;
                background: var(--bg-card-elevated);
                border: 1px solid var(--border-color);
                border-radius: 11px;
            }
            #view-task-modal .vtm-times-grid {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 8px;
            }
            #view-task-modal .vtm-time-box {
                padding: 9px 11px;
                background: var(--bg-card-elevated);
                border: 1px solid var(--border-color);
                border-radius: 10px;
                min-width: 0;
            }
            #view-task-modal .vtm-footer {
                padding: 12px 18px;
                background: var(--bg-card-elevated);
                border-top: 1px solid var(--border-color);
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                flex-shrink: 0;
            }
            @media (max-width: 520px) {
                #view-task-modal {
                    padding: 10px !important;
                    align-items: center !important;
                }
                #view-task-modal .vtm-card {
                    max-height: calc(100dvh - 20px);
                    border-radius: 14px;
                }
                #view-task-modal .vtm-body {
                    padding: 14px;
                    gap: 11px;
                }
                #view-task-modal .vtm-times-grid {
                    grid-template-columns: 1fr;
                    gap: 7px;
                }
                #view-task-modal .vtm-time-box {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                    padding: 8px 11px;
                }
                #view-task-modal .vtm-footer {
                    padding: 10px 14px;
                }
            }
        </style>
        <div class="modal-card vtm-card">
            <div class="modal-header" style="padding: 14px 18px; background: var(--bg-card-elevated); border-bottom: 1px solid var(--border-color); flex-shrink: 0;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 34px; height: 34px; border-radius: 9px; background: rgba(16, 185, 129, 0.14); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 17px; flex-shrink: 0;">📌</div>
                    <h3 style="margin: 0; font-size: 15.5px; font-weight: 800; color: var(--text-main);">Task Details</h3>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('view-task-modal')">✕</button>
            </div>
            <div class="modal-body vtm-body">
                <!-- Title + Single-Line Status -->
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;">
                    <div style="min-width: 0; flex: 1;">
                        <div class="vtm-lbl">Task Title</div>
                        <div id="view-task-title" style="font-size: 16px; font-weight: 800; color: var(--text-main); line-height: 1.3; word-break: break-word;">—</div>
                    </div>
                    <div id="view-task-status-badge" style="flex-shrink: 0; margin-top: 2px;">—</div>
                </div>

                <!-- Assignee + WhatsApp Quick Action -->
                <div class="vtm-meta-card">
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-size: 10.5px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em;">Assigned To</div>
                        <div id="view-task-emp-name" style="font-weight: 700; color: var(--text-main); font-size: 13px; margin-top: 2px; line-height: 1.3;">—</div>
                    </div>
                    <div id="view-task-wa-wrap" style="flex-shrink: 0;"></div>
                </div>

                <!-- Instructions -->
                <div>
                    <div class="vtm-lbl">Instructions / Notes</div>
                    <div id="view-task-desc" style="padding: 10px 12px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: 10px; font-size: 13px; color: var(--text-main); white-space: pre-wrap; line-height: 1.5; word-break: break-word;">—</div>
                </div>

                <!-- Path / Link -->
                <div id="view-task-link-section">
                    <div class="vtm-lbl">Path / Link</div>
                    <div id="view-task-link">—</div>
                </div>

                <!-- Dates Grid -->
                <div class="vtm-times-grid">
                    <div class="vtm-time-box">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 700;">📅 Start</span>
                        <div id="view-task-start-date" style="font-size: 12px; font-weight: 700; color: #059669; font-family: 'JetBrains Mono', monospace; margin-top: 2px;">—</div>
                    </div>
                    <div class="vtm-time-box">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 700;">🕒 Assigned</span>
                        <div id="view-task-created-at" style="font-size: 12px; font-weight: 700; color: var(--text-main); font-family: 'JetBrains Mono', monospace; margin-top: 2px;">—</div>
                    </div>
                    <div class="vtm-time-box">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 700;">✅ Completed</span>
                        <div id="view-task-completed-at" style="font-size: 12px; font-weight: 700; color: #10b981; font-family: 'JetBrains Mono', monospace; margin-top: 2px;">—</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer vtm-footer">
                <div style="display: flex; align-items: center; gap: 6px;">
                    <button type="button" id="view-task-edit-btn" class="btn btn-outline" onclick="" style="padding: 7px 12px; font-size: 12.5px; font-weight: 700; border-radius: 8px;">✏️ Edit</button>
                    <button type="button" id="view-task-delete-btn" class="btn btn-outline" onclick="" style="padding: 7px 12px; font-size: 12.5px; color: #dc2626; border-color: rgba(220, 38, 38, 0.35); font-weight: 700; border-radius: 8px;">🗑️ Delete</button>
                </div>
                <button type="button" class="btn btn-primary" onclick="closeModal('view-task-modal')" style="padding: 7px 18px; font-size: 12.5px; font-weight: 700; border-radius: 8px;">Close</button>
            </div>
        </div>
    </div>

    <!-- MODAL: PERSON'S TASKS LIST -->
    <div id="person-tasks-modal" class="modal-overlay">
        <style>
            #person-tasks-modal .ptm-card {
                max-width: 980px;
                width: 95%;
                max-height: calc(100dvh - 28px);
                display: flex;
                flex-direction: column;
                border-radius: 16px;
                overflow: hidden;
            }
            #person-tasks-modal .ptm-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                border-bottom: 1px solid var(--border-color);
                padding: 14px 20px;
                gap: 12px;
                background: var(--bg-card);
                flex-shrink: 0;
            }
            #person-tasks-modal .ptm-person {
                display: flex;
                align-items: center;
                gap: 12px;
                min-width: 0;
                flex: 1;
            }
            #person-tasks-modal .ptm-hdr-actions {
                display: flex;
                align-items: center;
                gap: 10px;
                flex-shrink: 0;
            }
            #person-tasks-modal .ptm-filter-bar {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 10px;
                padding: 10px 20px;
                background: var(--bg-card-elevated);
                border-bottom: 1px solid var(--border-color);
                flex-shrink: 0;
            }
            #person-tasks-modal .ptm-pills {
                display: flex;
                align-items: center;
                gap: 6px;
                flex-wrap: wrap;
            }
            #person-tasks-modal .ptm-search-wrap {
                position: relative;
                min-width: 210px;
                flex: 0 1 250px;
            }
            #person-tasks-modal .ptm-body {
                padding: 0;
                flex: 1;
                min-height: 360px;
                max-height: 62vh;
                overflow-y: auto;
                overflow-x: hidden;
                scrollbar-width: thin;
            }
            #person-tasks-modal .ptm-mobile-cards {
                display: none;
            }
            @media (max-width: 768px) {
                #person-tasks-modal {
                    padding: 10px !important;
                    align-items: center !important;
                }
                #person-tasks-modal .ptm-card {
                    width: 100%;
                    max-height: calc(100dvh - 20px);
                    border-radius: 14px;
                }
                #person-tasks-modal .ptm-header {
                    padding: 12px 14px;
                    flex-wrap: wrap;
                    align-items: flex-start;
                    position: relative;
                }
                #person-tasks-modal .ptm-person {
                    padding-right: 36px;
                }
                #person-tasks-modal .ptm-close-btn {
                    position: absolute;
                    top: 10px;
                    right: 10px;
                }
                #person-tasks-modal .ptm-hdr-actions {
                    width: 100%;
                    margin-top: 2px;
                }
                #person-tasks-modal #btn-person-assign-task {
                    width: 100%;
                    justify-content: center;
                    padding: 8px 14px !important;
                }
                #person-tasks-modal .ptm-filter-bar {
                    padding: 10px 12px;
                    gap: 8px;
                    flex-direction: column;
                    align-items: stretch;
                    width: 100%;
                    max-width: 100%;
                    min-width: 0;
                    box-sizing: border-box;
                    overflow: hidden;
                }
                #person-tasks-modal .ptm-pills {
                    display: flex;
                    flex-wrap: nowrap;
                    width: 100%;
                    max-width: 100%;
                    min-width: 0;
                    overflow-x: auto;
                    overflow-y: hidden;
                    -webkit-overflow-scrolling: touch;
                    touch-action: pan-x;
                    scrollbar-width: none;
                    padding-bottom: 2px;
                }
                #person-tasks-modal .ptm-pills::-webkit-scrollbar {
                    display: none;
                }
                #person-tasks-modal .ptm-pills button {
                    flex-shrink: 0;
                    white-space: nowrap;
                }
                #person-tasks-modal .ptm-search-wrap {
                    min-width: 0;
                    flex: unset;
                    width: 100%;
                }
                #person-tasks-modal .ptm-search-wrap .input-control {
                    height: 36px !important;
                    border-radius: 9px !important;
                }
                #person-tasks-modal .ptm-body {
                    min-height: 220px;
                    max-height: none;
                    padding: 10px 12px;
                    background: var(--bg-card-elevated);
                }
                #person-tasks-modal .ptm-desktop-table {
                    display: none !important;
                }
                #person-tasks-modal .ptm-mobile-cards {
                    display: flex;
                    flex-direction: column;
                    gap: 9px;
                }
            }
        </style>
        <div class="modal-card modal-card-xl ptm-card">
            <div class="modal-header ptm-header">
                <div class="ptm-person">
                    <div id="person-tasks-avatar" class="admin-inspector-avatar" style="width: 42px; height: 42px; font-size: 17px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #2563eb; color: #fff; font-weight: 800; flex-shrink: 0;">👤</div>
                    <div style="min-width: 0;">
                        <h3 id="person-tasks-name" style="margin: 0; font-size: 16px; font-weight: 800; color: var(--text-main); line-height: 1.2;">Employee Name</h3>
                        <div id="person-tasks-designation" style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">Designation · Department</div>
                    </div>
                </div>
                <div class="ptm-hdr-actions">
                    <button type="button" class="btn btn-primary" id="btn-person-assign-task" style="padding: 7px 14px; font-size: 12.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; border-radius: 8px;">
                        <span>➕</span> <span>Assign Task</span>
                    </button>
                    <button type="button" class="btn-modal-close ptm-close-btn" onclick="closeModal('person-tasks-modal')">✕</button>
                </div>
            </div>

            <!-- Interactive Status Filter Strip & Search -->
            <div class="ptm-filter-bar">
                <div class="ptm-pills" id="person-tasks-kpi-pills">
                    <!-- Clickable status filter pills dynamically populated -->
                </div>
                <div class="ptm-search-wrap">
                    <input type="text" id="person-tasks-search-input" class="input-control" placeholder="🔍 Search tasks..." oninput="filterPersonTasksModal()" autocomplete="off" style="width: 100%; height: 32px; padding: 0 10px; font-size: 12px; background: var(--bg-card); border-radius: 7px;">
                </div>
            </div>

            <div class="modal-body ptm-body">
                <div class="table-responsive ptm-desktop-table" style="margin: 0;">
                    <table class="interactive-table" style="margin: 0; border-radius: 0;">
                        <thead style="position: sticky; top: 0; z-index: 2;">
                            <tr>
                                <th style="text-align: left; padding-left: 18px;">Task &amp; Details</th>
                                <th style="width: 1%; white-space: nowrap;">Assigned By</th>
                                <th style="width: 1%; white-space: nowrap;">Start Date</th>
                                <th style="width: 1%; white-space: nowrap;">Completed</th>
                                <th style="width: 1%; white-space: nowrap;">Status</th>
                                <th style="width: 1%; white-space: nowrap; text-align: right; padding-right: 18px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="person-tasks-tbody">
                            <!-- Populated dynamically -->
                        </tbody>
                    </table>
                </div>
                <div id="person-tasks-mobile-cards" class="ptm-mobile-cards">
                    <!-- Native Mobile Task Cards populated dynamically -->
                </div>
            </div>
            <div class="modal-footer" style="padding: 10px 16px; display: flex; justify-content: flex-end; border-top: 1px solid var(--border-color); flex-shrink: 0;">
                <button type="button" class="btn btn-outline" onclick="closeModal('person-tasks-modal')" style="padding: 6px 16px; font-size: 12.5px; font-weight: 600; border-radius: 8px;">Close</button>
            </div>
        </div>
    </div>

    <!-- MODAL: ADD EMPLOYEE -->
    <div id="add-employee-modal" class="modal-overlay">
        <div class="modal-card modal-card-lg emp-form-modal-card" style="max-width: 740px;">
            <div class="modal-header emp-form-modal-header">
                <div>
                    <h3>Add Employee</h3>
                    <p class="emp-form-modal-sub">Create staff profile, login credentials, shift schedule, and compensation.</p>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('add-employee-modal')" aria-label="Close">✕</button>
            </div>
            <form id="add-employee-form" onsubmit="handleAddEmployeeSubmit(event)">
                <div class="modal-body emp-form-modal-body">
                    <!-- Section 1: Identity & Legal Master Data -->
                    <div class="modal-section">
                        <div class="modal-section-title">Identity &amp; Legal Information</div>
                        
                        <div class="emp-identity-layout">
                            <!-- Passport-Size Photo Box -->
                            <div class="emp-photo-col">
                                <div class="emp-photo-thumb-wrap">
                                    <div id="add-emp-avatar-preview" class="emp-photo-preview" onclick="document.getElementById('add-emp-avatar-file').click()" title="Click to upload photo">
                                        <svg class="emp-photo-ico" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                        <span class="emp-photo-ph-lbl">Passport<br>Photo</span>
                                    </div>
                                    <button type="button" onclick="clearAvatarPreview('add')" id="add-emp-avatar-clear-btn" class="emp-photo-clear-btn" style="display: none;" title="Remove photo" aria-label="Remove photo">✕</button>
                                </div>
                                <div class="emp-photo-meta">
                                    <div class="emp-photo-meta-title">Profile Photo</div>
                                    <div class="emp-photo-meta-hint">JPG, PNG or WebP · Max 500 KB</div>
                                    <input type="file" id="add-emp-avatar-file" accept="image/*" style="display: none;" onchange="handleAvatarFileSelect(this, 'add-emp-avatar-preview', 'add-emp-avatar-base64', 'add')">
                                    <input type="hidden" id="add-emp-avatar-base64">
                                    <button type="button" class="emp-act-btn emp-act-roles emp-photo-upload-btn" onclick="document.getElementById('add-emp-avatar-file').click()">
                                        Upload Photo
                                    </button>
                                </div>
                            </div>

                            <!-- Identity Form Fields -->
                            <div class="emp-identity-fields">
                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label class="form-label">Full Name *</label>
                                        <div class="emp-prefix-group">
                                            <select id="add-emp-salutation" class="input-control emp-prefix-sel" onchange="handleSalutationChange('add')" aria-label="Title">
                                                <option value="">—</option>
                                                <option value="Mr.">Mr.</option>
                                                <option value="Ms.">Ms.</option>
                                                <option value="Mrs.">Mrs.</option>
                                                <option value="Dr.">Dr.</option>
                                            </select>
                                            <input type="text" id="add-emp-name" class="input-control emp-prefix-inp" placeholder="e.g. Ali Raza" required>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" id="add-emp-father-label">Father / Husband Name</label>
                                        <div class="emp-prefix-group">
                                            <select id="add-emp-relation" class="input-control emp-prefix-sel" onchange="handleRelationChange('add')" aria-label="Relation">
                                                <option value="">—</option>
                                                <option value="S/O">S/O</option>
                                                <option value="D/O">D/O</option>
                                                <option value="W/O">W/O</option>
                                            </select>
                                            <input type="text" id="add-emp-father-name" class="input-control emp-prefix-inp" placeholder="e.g. Muhammad Raza">
                                        </div>
                                    </div>
                                </div>

                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label class="form-label">Employee Code</label>
                                        <input type="text" id="add-emp-code" class="input-control" placeholder="e.g. DP-104 (Auto)" style="font-weight: 700; color: var(--primary);">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">📱 Phone / WhatsApp</label>
                                        <input type="text" id="add-emp-phone" class="input-control" placeholder="e.g. 03001234567" style="font-weight: 600;">
                                    </div>
                                </div>

                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label class="form-label">CNIC No.</label>
                                        <input type="text" id="add-emp-cnic" class="input-control" placeholder="e.g. 35202-1234567-1">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Account Status</label>
                                        <select id="add-emp-status" class="input-control" style="font-weight: 600;">
                                            <option value="1" selected>🟢 Active (Normal Working Staff)</option>
                                            <option value="0">⛔ Deactivated</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: Portal Login Access (Optional) -->
                    <div class="modal-section">
                        <div class="modal-section-title">👤 System Login Access</div>
                        
                        <!-- Row 1: Enable System Login Access & System Role & Access -->
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Portal Authentication</label>
                                <div style="display: flex; justify-content: space-between; align-items: center; background: var(--bg-card-elevated); padding: 0 14px; height: 38px; border-radius: var(--radius-md); border: 1px solid var(--border-color); box-sizing: border-box;">
                                    <label for="add-emp-can-login" style="font-size: 13px; font-weight: 700; color: var(--text-main); display: flex; align-items: center; gap: 6px; cursor: pointer; margin: 0; user-select: none;">
                                        🔑 Enable System Login Access
                                    </label>
                                    <input type="checkbox" id="add-emp-can-login" style="width: 18px; height: 18px; cursor: pointer; accent-color: var(--primary);" onchange="toggleLoginCredentialsSection('add', this.checked)">
                                </div>
                            </div>
                            <div class="form-group" id="add-emp-role-group">
                                <label class="form-label">System Role & Access</label>
                                <select id="add-emp-role" class="input-control" style="font-weight: 600;" onchange="syncWorksheetToggleForRole('add', this.value)">
                                    <option value="employee" selected>👤 Staff Member</option>
                                    <option value="super_admin">👑 Super Admin</option>
                                    <option value="hr">👥 HR Manager</option>
                                    <option value="it_admin">🛠️ IT &amp; Systems Admin</option>
                                    <option value="hod">🏢 Head of Department (HOD)</option>
                                    <option value="deputy_hod">📋 Deputy HOD / Asst. Manager</option>
                                    <option value="shift_supervisor">🛡️ Shift / Floor Supervisor</option>
                                    <option value="team_lead">⭐ Team Lead</option>
                                    <option value="coordinator">🎯 Task Coordinator</option>
                                    <option value="quality_auditor">🔍 Quality Auditor</option>
                                </select>
                                <div id="add-emp-role-badge" style="display: none; height: 38px; align-items: center; padding: 0 12px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); font-weight: 600; font-size: 13px; color: var(--text-main); user-select: none;">
                                    👤 Staff Member
                                </div>
                            </div>
                        </div>

                        <!-- Row 2: Official Email Address * & Initial Password * -->
                        <div id="add-emp-login-fields" style="display: none; margin-top: 10px;">
                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label class="form-label">Official Email Address <span id="add-emp-email-required-mark" style="color: #ef4444;">*</span></label>
                                    <input type="email" id="add-emp-email" class="input-control" placeholder="e.g. employee@discoverpakistan.tv" autocomplete="username">
                                </div>
                                <div class="form-group">
                                    <div class="pwd-label-row">
                                        <label class="form-label" for="add-emp-password" style="margin: 0;">Initial Password <span style="color: #ef4444;">*</span></label>
                                        <div class="pwd-label-actions">
                                            <button type="button" class="pwd-inline-link" onclick="autoGenerateEmployeePassword('add-emp-password', 'add-emp-pwd-strength')" title="Generate a strong random password">Generate</button>
                                            <button type="button" class="pwd-inline-link pwd-copy-link" id="add-emp-password-copy-btn" style="display: none;" onclick="copyEmployeePassword('add-emp-password')" title="Copy password">Copy</button>
                                        </div>
                                    </div>
                                    <div class="password-input-wrapper" style="position: relative; width: 100%; display: flex; align-items: center;">
                                        <input type="password" id="add-emp-password" class="input-control" value="" placeholder="Min 8 chars (letters &amp; numbers)" autocomplete="new-password" oninput="updatePasswordStrengthUI('add-emp-password', 'add-emp-pwd-strength')" style="width: 100%; padding-right: 38px; box-sizing: border-box;">
                                        <button type="button" class="btn-eye-toggle" onclick="togglePasswordInputVisibility('add-emp-password', this)" title="Show/Hide Password" aria-label="Toggle password visibility">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                        </button>
                                    </div>
                                    <div id="add-emp-pwd-strength" class="pwd-strength-wrap" style="display: none;"></div>
                                </div>
                            </div>
                            <div style="margin-top: 10px; display: flex; justify-content: space-between; align-items: center; gap: 10px; background: var(--bg-card); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                                <label for="add-emp-requires-worksheet" style="cursor: pointer; margin: 0; user-select: none;">
                                    <span style="display: block; font-size: 12.5px; font-weight: 700; color: var(--text-main);">Daily Worksheet Required</span>
                                    <span style="display: block; font-size: 11px; color: var(--text-muted); margin-top: 1px;">Uncheck for HODs, managers, or staff who don't submit daily worksheets.</span>
                                </label>
                                <input type="checkbox" id="add-emp-requires-worksheet" checked style="width: 17px; height: 17px; cursor: pointer; accent-color: var(--primary); flex-shrink: 0;">
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Department, Team & Shift -->
                    <div class="modal-section" id="add-emp-dept-section">
                        <div class="modal-section-title">🏢 Department & Shift Schedule</div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Designation / Title</label>
                                <input type="text" id="add-emp-designation" class="input-control" placeholder="e.g. Content Creator, Video Editor">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Employment Type</label>
                                <select id="add-emp-employment-type" class="input-control" style="font-weight: 600;" onchange="handleEmploymentTypeChange('add', this.value)">
                                    <option value="full_time" selected>💼 Regular Employee (Full-Time)</option>
                                    <option value="internship">🎓 Internee / Trainee</option>
                                    <option value="contract">📄 Contractual Staff</option>
                                    <option value="probation">⏳ Probationary Staff</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Department</label>
                                <select id="add-emp-dept" class="input-control">
                                    <option value="">-- Select Department --</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Assigned Team</label>
                                <select id="add-emp-team" class="input-control">
                                    <option value="">-- Unassigned --</option>
                                    <!-- Populated dynamically based on selected department -->
                                </select>
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Expected Shift Hours</label>
                                <select id="add-emp-shift-hours" class="input-control" style="font-weight: 700; color: var(--primary);">
                                    <option value="8.0" selected>⏱️ 8.0 Hours</option>
                                    <option value="9.0">⏱️ 9.0 Hours</option>
                                    <option value="7.0">⏱️ 7.0 Hours</option>
                                    <option value="6.0">⏱️ 6.0 Hours</option>
                                    <option value="10.0">⏱️ 10.0 Hours</option>
                                    <option value="12.0">⏱️ 12.0 Hours</option>
                                    <option value="0.0">🌐 Flexible</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">⏱️ Shift Timing</label>
                                <select id="add-emp-shift-timing-select" class="input-control" style="font-weight: 600;" onchange="handleShiftTimingPresetChange('add')">
                                    <option value="10:00 AM TO 6:00 PM" selected>10:00 AM TO 6:00 PM</option>
                                    <option value="9:00 AM TO 5:00 PM">9:00 AM TO 5:00 PM</option>
                                    <option value="8:00 AM TO 4:00 PM">8:00 AM TO 4:00 PM</option>
                                    <option value="12:00 PM TO 8:00 PM">12:00 PM TO 8:00 PM</option>
                                    <option value="1:00 PM TO 9:00 PM">1:00 PM TO 9:00 PM</option>
                                    <option value="2:00 PM TO 10:00 PM">2:00 PM TO 10:00 PM</option>
                                    <option value="4:00 PM TO 12:00 AM">4:00 PM TO 12:00 AM</option>
                                    <option value="6:00 PM TO 2:00 AM">6:00 PM TO 2:00 AM</option>
                                    <option value="11:00 PM TO 7:00 AM">11:00 PM TO 7:00 AM</option>
                                    <option value="12:00 AM TO 8:00 AM">12:00 AM TO 8:00 AM</option>
                                    <option value="Flexible Hours">🌐 Flexible Hours</option>
                                    <option value="custom">✏️ Custom...</option>
                                </select>
                                <div id="add-emp-custom-timing-box" style="display: none; margin-top: 6px; padding: 6px 10px; background: rgba(59, 130, 246, 0.05); border: 1px dashed var(--primary); border-radius: var(--radius-sm); gap: 8px; align-items: center;">
                                    <div style="flex: 1;">
                                        <label style="font-size: 10px; color: var(--text-muted); display: block; margin-bottom: 2px;">Start Time</label>
                                        <input type="time" id="add-emp-custom-start" class="input-control" style="font-size: 12px; padding: 4px 6px;" value="10:00" onchange="syncCustomShiftTiming('add')">
                                    </div>
                                    <span style="font-size: 11px; color: var(--text-muted); margin-top: 14px; font-weight: 700;">TO</span>
                                    <div style="flex: 1;">
                                        <label style="font-size: 10px; color: var(--text-muted); display: block; margin-bottom: 2px;">End Time</label>
                                        <input type="time" id="add-emp-custom-end" class="input-control" style="font-size: 12px; padding: 4px 6px;" value="18:00" onchange="syncCustomShiftTiming('add')">
                                    </div>
                                </div>
                                <input type="hidden" id="add-emp-shift-timing" value="10:00 AM TO 6:00 PM">
                            </div>
                        </div>

                        <div class="form-grid-3" style="margin-top: 10px;">
                            <div class="form-group">
                                <label class="form-label">🏖️ Weekly Off</label>
                                <select id="add-emp-weekly-off" class="input-control" style="font-weight: 600;">
                                    <option value="Sunday" selected>Sunday</option>
                                    <option value="Monday">Monday</option>
                                    <option value="Tuesday">Tuesday</option>
                                    <option value="Wednesday">Wednesday</option>
                                    <option value="Thursday">Thursday</option>
                                    <option value="Friday">Friday</option>
                                    <option value="Saturday">Saturday</option>
                                    <option value="Once in Month">Once in Month</option>
                                    <option value="Friday & Saturday">Friday &amp; Saturday</option>
                                    <option value="Saturday & Sunday">Saturday &amp; Sunday</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">🕒 Late Policy</label>
                                <select id="add-emp-shift-policy" class="input-control" style="font-weight: 600;" onchange="handleShiftPolicyChange('add', this.value)">
                                    <option value="fixed" selected>⏱️ Fixed / Roster Shift</option>
                                    <option value="rotational">🔄 Rotational Shift</option>
                                    <option value="flexible">🟢 Flexible Hours</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">⏱️ Grace (Mins)</label>
                                <input type="number" id="add-emp-late-grace" class="input-control" value="15" min="0" max="120" style="font-weight: 600;">
                            </div>
                        </div>
                    </div>

                    <!-- Section 4: Salary, Bank & Entitlements (Confidential - HR & Super Admin Only) -->
                    <div class="modal-section" id="add-emp-salary-section" style="<?= $canViewSalaryModal ? '' : 'display: none !important;' ?>">
                        <div class="modal-section-title">💵 Salary, Allowances & Bank Disbursal <span style="font-size: 11px; font-weight: normal; color: var(--text-muted);">(Confidential • HR / Admin Only)</span></div>
                        <div class="form-grid-3">
                            <div class="form-group">
                                <label class="form-label">Gross / Base Salary (PKR)</label>
                                <input type="number" id="add-emp-salary" class="input-control" placeholder="e.g. 75000" min="0" step="any" style="font-weight: 700;">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Fixed Fuel / Mobile Allow.</label>
                                <input type="number" id="add-emp-fixed-allowance" class="input-control" placeholder="e.g. 5000" min="0" step="any">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Joining Date</label>
                                <input type="date" id="add-emp-joining-date" class="input-control">
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Bank Name</label>
                                <select id="add-emp-bank-name" class="input-control">
                                    <option value="UBL" selected>🏦 UBL (United Bank Limited)</option>
                                    <option value="Meezan Bank">🏦 Meezan Bank</option>
                                    <option value="HBL">🏦 HBL (Habib Bank Limited)</option>
                                    <option value="MCB">🏦 MCB Bank</option>
                                    <option value="Allied Bank">🏦 Allied Bank</option>
                                    <option value="Bank Alfalah">🏦 Bank Alfalah</option>
                                    <option value="Faysal Bank">🏦 Faysal Bank</option>
                                    <option value="Other Bank">🏛️ Other Commercial Bank</option>
                                    <option value="Cash">💵 Cash / Direct Counter</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Bank Account / IBAN No.</label>
                                <input type="text" id="add-emp-bank-account" class="input-control" placeholder="e.g. 0123456789012 or PK00UNIL...">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer emp-form-modal-footer emp-form-modal-footer-end">
                    <button type="button" class="btn btn-outline" onclick="closeModal('add-employee-modal')">Cancel</button>
                    <button type="submit" class="emp-primary-btn">Create Employee</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: EDIT EMPLOYEE -->
    <div id="edit-employee-modal" class="modal-overlay">
        <div class="modal-card modal-card-lg emp-form-modal-card" style="max-width: 740px;">
            <div class="modal-header emp-form-modal-header">
                <div>
                    <h3 id="edit-emp-modal-title">Edit Employee</h3>
                    <p id="edit-emp-modal-subtitle" class="emp-form-modal-sub">Update staff profile, role, department, shift, and bank details.</p>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('edit-employee-modal')" aria-label="Close">✕</button>
            </div>
            <form id="edit-employee-form" onsubmit="handleEditEmployeeSubmit(event)">
                <input type="hidden" id="edit-emp-id">
                <div class="modal-body emp-form-modal-body">
                    <!-- Section 1: Identity & Legal Master Data -->
                    <div class="modal-section" id="edit-emp-identity-section">
                        <div class="modal-section-title" id="edit-emp-identity-title">Identity &amp; Legal Information</div>
                        
                        <div class="emp-identity-layout">
                            <!-- Passport-Size Photo Box -->
                            <div id="edit-emp-photo-col" class="emp-photo-col">
                                <div class="emp-photo-thumb-wrap">
                                    <div id="edit-emp-avatar-preview" class="emp-photo-preview" onclick="document.getElementById('edit-emp-avatar-file').click()" title="Click to upload photo">
                                        <svg class="emp-photo-ico" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                        <span class="emp-photo-ph-lbl">Passport<br>Photo</span>
                                    </div>
                                    <button type="button" onclick="clearAvatarPreview('edit')" id="edit-emp-avatar-clear-btn" class="emp-photo-clear-btn" style="display: none;" title="Remove photo" aria-label="Remove photo">✕</button>
                                </div>
                                <div class="emp-photo-meta">
                                    <div class="emp-photo-meta-title">Profile Photo</div>
                                    <div class="emp-photo-meta-hint">JPG, PNG or WebP · Max 500 KB</div>
                                    <input type="file" id="edit-emp-avatar-file" accept="image/*" style="display: none;" onchange="handleAvatarFileSelect(this, 'edit-emp-avatar-preview', 'edit-emp-avatar-base64', 'edit')">
                                    <input type="hidden" id="edit-emp-avatar-base64">
                                    <button type="button" class="emp-act-btn emp-act-roles emp-photo-upload-btn" onclick="document.getElementById('edit-emp-avatar-file').click()">
                                        Change Photo
                                    </button>
                                </div>
                            </div>

                            <!-- Identity Form Fields -->
                            <div class="emp-identity-fields">
                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label class="form-label">Full Name *</label>
                                        <div class="emp-prefix-group">
                                            <select id="edit-emp-salutation" class="input-control emp-prefix-sel" onchange="handleSalutationChange('edit')" aria-label="Title">
                                                <option value="">—</option>
                                                <option value="Mr.">Mr.</option>
                                                <option value="Ms.">Ms.</option>
                                                <option value="Mrs.">Mrs.</option>
                                                <option value="Dr.">Dr.</option>
                                            </select>
                                            <input type="text" id="edit-emp-name" class="input-control emp-prefix-inp" required>
                                        </div>
                                    </div>
                                    <div class="form-group" id="edit-emp-father-group">
                                        <label class="form-label" id="edit-emp-father-label">Father / Husband Name</label>
                                        <div class="emp-prefix-group">
                                            <select id="edit-emp-relation" class="input-control emp-prefix-sel" onchange="handleRelationChange('edit')" aria-label="Relation">
                                                <option value="">—</option>
                                                <option value="S/O">S/O</option>
                                                <option value="D/O">D/O</option>
                                                <option value="W/O">W/O</option>
                                            </select>
                                            <input type="text" id="edit-emp-father-name" class="input-control emp-prefix-inp" placeholder="e.g. Muhammad Raza">
                                        </div>
                                    </div>
                                </div>

                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label class="form-label">Employee Code</label>
                                        <input type="text" id="edit-emp-code" class="input-control" placeholder="e.g. DP-104" style="font-weight: 700; color: var(--primary);">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">📱 Phone / WhatsApp</label>
                                        <input type="text" id="edit-emp-phone" class="input-control" placeholder="e.g. 03001234567" style="font-weight: 600;">
                                    </div>
                                </div>

                                <div class="form-grid-2" id="edit-emp-legal-row">
                                    <div class="form-group" id="edit-emp-cnic-group">
                                        <label class="form-label">CNIC No.</label>
                                        <input type="text" id="edit-emp-cnic" class="input-control" placeholder="e.g. 35202-1234567-1">
                                    </div>
                                    <div class="form-group" id="edit-emp-status-group">
                                        <label class="form-label">Account Status</label>
                                        <select id="edit-emp-status" class="input-control" style="font-weight: 600;">
                                            <option value="1">🟢 Active (Normal Working Staff)</option>
                                            <option value="0">⛔ Deactivated</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: Portal Login Access (Optional) -->
                    <div class="modal-section">
                        <div class="modal-section-title">👤 System Login Access</div>
                        
                        <!-- Row 1: Enable System Login Access & System Role & Access -->
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Portal Authentication</label>
                                <div style="display: flex; justify-content: space-between; align-items: center; background: var(--bg-card-elevated); padding: 0 14px; height: 38px; border-radius: var(--radius-md); border: 1px solid var(--border-color); box-sizing: border-box;">
                                    <label for="edit-emp-can-login" style="font-size: 13px; font-weight: 700; color: var(--text-main); display: flex; align-items: center; gap: 6px; cursor: pointer; margin: 0; user-select: none;">
                                        🔑 Enable System Login Access
                                    </label>
                                    <input type="checkbox" id="edit-emp-can-login" checked style="width: 18px; height: 18px; cursor: pointer; accent-color: var(--primary);" onchange="toggleLoginCredentialsSection('edit', this.checked)">
                                </div>
                            </div>
                            <div class="form-group" id="edit-emp-role-group">
                                <label class="form-label">System Role & Access</label>
                                <select id="edit-emp-role" class="input-control" style="font-weight: 600;" onchange="syncWorksheetToggleForRole('edit', this.value)">
                                    <option value="employee">👤 Staff Member</option>
                                    <option value="super_admin">👑 Super Admin</option>
                                    <option value="hr">👥 HR Manager</option>
                                    <option value="it_admin">🛠️ IT &amp; Systems Admin</option>
                                    <option value="hod">🏢 Head of Department (HOD)</option>
                                    <option value="deputy_hod">📋 Deputy HOD / Asst. Manager</option>
                                    <option value="shift_supervisor">🛡️ Shift / Floor Supervisor</option>
                                    <option value="team_lead">⭐ Team Lead</option>
                                    <option value="coordinator">🎯 Task Coordinator</option>
                                    <option value="quality_auditor">🔍 Quality Auditor</option>
                                </select>
                                <div id="edit-emp-role-badge" style="display: none; height: 38px; align-items: center; padding: 0 12px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); font-weight: 600; font-size: 13px; color: var(--text-main); user-select: none;">
                                    👤 Staff Member
                                </div>
                            </div>
                        </div>

                        <!-- Row 2: Official Email Address * & Set / Reset Password -->
                        <div id="edit-emp-login-fields" style="display: block; margin-top: 10px;">
                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label class="form-label">Official Email Address <span id="edit-emp-email-required-mark" style="color: #ef4444;">*</span></label>
                                    <input type="email" id="edit-emp-email" class="input-control" placeholder="e.g. employee@discoverpakistan.tv" autocomplete="username">
                                </div>
                                <div class="form-group">
                                    <div class="pwd-label-row">
                                        <label class="form-label" for="edit-emp-password" style="margin: 0;">Reset Password <small style="color: var(--text-muted); font-weight: 400; text-transform: none;">(Optional)</small></label>
                                        <div class="pwd-label-actions">
                                            <button type="button" class="pwd-inline-link" onclick="autoGenerateEmployeePassword('edit-emp-password', 'edit-emp-pwd-strength')" title="Generate a strong random password">Generate</button>
                                            <button type="button" class="pwd-inline-link pwd-copy-link" id="edit-emp-password-copy-btn" style="display: none;" onclick="copyEmployeePassword('edit-emp-password')" title="Copy password">Copy</button>
                                        </div>
                                    </div>
                                    <div class="password-input-wrapper" style="position: relative; width: 100%; display: flex; align-items: center;">
                                        <input type="password" id="edit-emp-password" class="input-control" placeholder="Leave blank to keep current" autocomplete="new-password" oninput="updatePasswordStrengthUI('edit-emp-password', 'edit-emp-pwd-strength')" style="width: 100%; padding-right: 38px; box-sizing: border-box;">
                                        <button type="button" class="btn-eye-toggle" onclick="togglePasswordInputVisibility('edit-emp-password', this)" title="Show/Hide Password" aria-label="Toggle password visibility">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                        </button>
                                    </div>
                                    <div id="edit-emp-pwd-strength" class="pwd-strength-wrap" style="display: none;"></div>
                                </div>
                            </div>
                            <div style="margin-top: 10px; display: flex; justify-content: space-between; align-items: center; gap: 10px; background: var(--bg-card); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                                <label for="edit-emp-requires-worksheet" style="cursor: pointer; margin: 0; user-select: none;">
                                    <span style="display: block; font-size: 12.5px; font-weight: 700; color: var(--text-main);">Daily Worksheet Required</span>
                                    <span style="display: block; font-size: 11px; color: var(--text-muted); margin-top: 1px;">Uncheck for HODs, managers, or staff who don't submit daily worksheets.</span>
                                </label>
                                <input type="checkbox" id="edit-emp-requires-worksheet" checked style="width: 17px; height: 17px; cursor: pointer; accent-color: var(--primary); flex-shrink: 0;">
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Department, Team & Shift -->
                    <div class="modal-section" id="edit-emp-dept-section">
                        <div class="modal-section-title">🏢 Department & Shift Schedule</div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Designation / Title</label>
                                <input type="text" id="edit-emp-designation" class="input-control" placeholder="e.g. Content Creator, Video Editor">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Employment Type</label>
                                <select id="edit-emp-employment-type" class="input-control" style="font-weight: 600;" onchange="handleEmploymentTypeChange('edit', this.value)">
                                    <option value="full_time">💼 Regular Employee (Full-Time)</option>
                                    <option value="internship">🎓 Internee / Trainee</option>
                                    <option value="contract">📄 Contractual Staff</option>
                                    <option value="probation">⏳ Probationary Staff</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-grid-2" style="margin-bottom: 10px;">
                            <div class="form-group">
                                <label class="form-label">Department</label>
                                <select id="edit-emp-dept" class="input-control">
                                    <!-- Populated dynamically -->
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Assigned Team</label>
                                <select id="edit-emp-team" class="input-control">
                                    <option value="">-- Unassigned --</option>
                                    <!-- Populated dynamically -->
                                </select>
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Expected Shift Hours</label>
                                <select id="edit-emp-shift-hours" class="input-control" style="font-weight: 700; color: var(--primary);">
                                    <option value="8.0">⏱️ 8.0 Hours</option>
                                    <option value="9.0">⏱️ 9.0 Hours</option>
                                    <option value="7.0">⏱️ 7.0 Hours</option>
                                    <option value="6.0">⏱️ 6.0 Hours</option>
                                    <option value="10.0">⏱️ 10.0 Hours</option>
                                    <option value="12.0">⏱️ 12.0 Hours</option>
                                    <option value="0.0">🌐 Flexible</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">⏱️ Shift Timing</label>
                                <select id="edit-emp-shift-timing-select" class="input-control" style="font-weight: 600;" onchange="handleShiftTimingPresetChange('edit')">
                                    <option value="10:00 AM TO 6:00 PM">10:00 AM TO 6:00 PM</option>
                                    <option value="9:00 AM TO 5:00 PM">9:00 AM TO 5:00 PM</option>
                                    <option value="8:00 AM TO 4:00 PM">8:00 AM TO 4:00 PM</option>
                                    <option value="12:00 PM TO 8:00 PM">12:00 PM TO 8:00 PM</option>
                                    <option value="1:00 PM TO 9:00 PM">1:00 PM TO 9:00 PM</option>
                                    <option value="2:00 PM TO 10:00 PM">2:00 PM TO 10:00 PM</option>
                                    <option value="4:00 PM TO 12:00 AM">4:00 PM TO 12:00 AM</option>
                                    <option value="6:00 PM TO 2:00 AM">6:00 PM TO 2:00 AM</option>
                                    <option value="11:00 PM TO 7:00 AM">11:00 PM TO 7:00 AM</option>
                                    <option value="12:00 AM TO 8:00 AM">12:00 AM TO 8:00 AM</option>
                                    <option value="Flexible Hours">🌐 Flexible Hours</option>
                                    <option value="custom">✏️ Custom...</option>
                                </select>
                                <div id="edit-emp-custom-timing-box" style="display: none; margin-top: 6px; padding: 6px 10px; background: rgba(59, 130, 246, 0.05); border: 1px dashed var(--primary); border-radius: var(--radius-sm); gap: 8px; align-items: center;">
                                    <div style="flex: 1;">
                                        <label style="font-size: 10px; color: var(--text-muted); display: block; margin-bottom: 2px;">Start Time</label>
                                        <input type="time" id="edit-emp-custom-start" class="input-control" style="font-size: 12px; padding: 4px 6px;" value="10:00" onchange="syncCustomShiftTiming('edit')">
                                    </div>
                                    <span style="font-size: 11px; color: var(--text-muted); margin-top: 14px; font-weight: 700;">TO</span>
                                    <div style="flex: 1;">
                                        <label style="font-size: 10px; color: var(--text-muted); display: block; margin-bottom: 2px;">End Time</label>
                                        <input type="time" id="edit-emp-custom-end" class="input-control" style="font-size: 12px; padding: 4px 6px;" value="18:00" onchange="syncCustomShiftTiming('edit')">
                                    </div>
                                </div>
                                <input type="hidden" id="edit-emp-shift-timing" value="10:00 AM TO 6:00 PM">
                            </div>
                        </div>

                        <div class="form-grid-3" style="margin-top: 10px;">
                            <div class="form-group">
                                <label class="form-label">🏖️ Weekly Off</label>
                                <select id="edit-emp-weekly-off" class="input-control" style="font-weight: 600;">
                                    <option value="Sunday">Sunday</option>
                                    <option value="Monday">Monday</option>
                                    <option value="Tuesday">Tuesday</option>
                                    <option value="Wednesday">Wednesday</option>
                                    <option value="Thursday">Thursday</option>
                                    <option value="Friday">Friday</option>
                                    <option value="Saturday">Saturday</option>
                                    <option value="Once in Month">Once in Month</option>
                                    <option value="Friday & Saturday">Friday &amp; Saturday</option>
                                    <option value="Saturday & Sunday">Saturday &amp; Sunday</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">🕒 Late Policy</label>
                                <select id="edit-emp-shift-policy" class="input-control" style="font-weight: 600;" onchange="handleShiftPolicyChange('edit', this.value)">
                                    <option value="fixed">⏱️ Fixed / Roster Shift</option>
                                    <option value="rotational">🔄 Rotational Shift</option>
                                    <option value="flexible">🟢 Flexible Hours</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">⏱️ Grace (Mins)</label>
                                <input type="number" id="edit-emp-late-grace" class="input-control" value="15" min="0" max="120" style="font-weight: 600;">
                            </div>
                        </div>
                    </div>

                    <!-- Section 4: Salary, Bank & Entitlements (Confidential - HR & Super Admin Only) -->
                    <div class="modal-section" id="edit-emp-salary-section" style="<?= $canViewSalaryModal ? '' : 'display: none !important;' ?>">
                        <div class="modal-section-title">💵 Salary, Allowances & Bank Disbursal <span style="font-size: 11px; font-weight: normal; color: var(--text-muted);">(Confidential • HR / Admin Only)</span></div>
                        <div class="form-grid-3">
                            <div class="form-group">
                                <label class="form-label">Gross / Base Salary (PKR)</label>
                                <input type="number" id="edit-emp-salary" class="input-control" placeholder="e.g. 75000" min="0" step="any" style="font-weight: 700;">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Fixed Fuel / Mobile Allow.</label>
                                <input type="number" id="edit-emp-fixed-allowance" class="input-control" placeholder="e.g. 5000" min="0" step="any">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Joining Date</label>
                                <input type="date" id="edit-emp-joining-date" class="input-control">
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">Bank Name</label>
                                <select id="edit-emp-bank-name" class="input-control">
                                    <option value="UBL">🏦 UBL (United Bank Limited)</option>
                                    <option value="Meezan Bank">🏦 Meezan Bank</option>
                                    <option value="HBL">🏦 HBL (Habib Bank Limited)</option>
                                    <option value="MCB">🏦 MCB Bank</option>
                                    <option value="Allied Bank">🏦 Allied Bank</option>
                                    <option value="Bank Alfalah">🏦 Bank Alfalah</option>
                                    <option value="Faysal Bank">🏦 Faysal Bank</option>
                                    <option value="Other Bank">🏛️ Other Commercial Bank</option>
                                    <option value="Cash">💵 Cash / Direct Counter</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Bank Account / IBAN No.</label>
                                <input type="text" id="edit-emp-bank-account" class="input-control" placeholder="e.g. 0123456789012 or PK00UNIL...">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer emp-form-modal-footer">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <button type="button" id="btn-modal-delete-emp" class="emp-act-btn emp-act-purge emp-modal-del-btn" onclick="openLifecycleFromEditModal('offboarding')" title="Offboard employee and record exit clearance" aria-label="Offboard Employee">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                            <span class="emp-modal-del-lbl">Offboard Employee</span>
                        </button>
                        <button type="button" id="btn-modal-emp-lifecycle" class="emp-act-btn emp-act-history" style="display: none;" onclick="openLifecycleFromEditModal('timeline')" title="View Career History, Official Letters & Offboarding">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            <span>History &amp; Letters</span>
                        </button>
                    </div>
                    <div class="emp-form-footer-right">
                        <button type="button" class="btn btn-outline" onclick="closeModal('edit-employee-modal')">Cancel</button>
                        <button type="submit" class="emp-primary-btn">Save Changes</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: EMPLOYEE LIFECYCLE (CAREER HISTORY, OFFICIAL LETTERS & OFFBOARDING) -->
    <div id="employee-lifecycle-modal" class="modal-overlay">
        <div class="modal-content lc-modal-card">
            <div class="lc-modal-header">
                <div class="lc-emp-head">
                    <div id="lc-emp-avatar" class="lc-avatar">?</div>
                    <div class="lc-emp-meta">
                        <div class="lc-emp-name-row">
                            <h3 id="lc-emp-name">Employee History</h3>
                            <span id="lc-emp-code" class="emp-code-pill">DP-000</span>
                            <span id="lc-emp-status-pill" class="lc-status-pill lc-status-active">Active</span>
                        </div>
                        <div id="lc-emp-sub" class="lc-emp-sub">Designation • Department • Tenure</div>
                    </div>
                </div>
                <button type="button" class="lc-close-btn" onclick="closeModal('employee-lifecycle-modal')" aria-label="Close">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>

            <!-- Lifecycle Tabs -->
            <div class="lc-tabs-bar" role="tablist">
                <button type="button" id="lc-tab-btn-timeline" class="lc-tab-btn active" onclick="switchLifecycleTab('timeline')">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    <span>Career Timeline</span>
                    <span id="lc-cnt-timeline" class="lc-tab-cnt">0</span>
                </button>
                <button type="button" id="lc-tab-btn-letters" class="lc-tab-btn" onclick="switchLifecycleTab('letters')" style="display: none;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    <span>Official Letters</span>
                    <span id="lc-cnt-letters" class="lc-tab-cnt">0</span>
                </button>
                <button type="button" id="lc-tab-btn-offboarding" class="lc-tab-btn" onclick="switchLifecycleTab('offboarding')" style="display: none;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <span id="lc-tab-offboarding-lbl">Offboarding &amp; Exit</span>
                </button>
            </div>

            <div class="lc-modal-body" id="lc-modal-body">
                <!-- Loading State -->
                <div id="lc-loading-state" class="lc-loading">
                    <div class="ws-skel-bar" style="width: 55%; height: 14px;"></div>
                    <div class="ws-skel-bar" style="width: 90%; height: 48px; margin-top: 12px;"></div>
                    <div class="ws-skel-bar" style="width: 82%; height: 48px; margin-top: 10px;"></div>
                </div>

                <!-- TAB 1: CAREER TIMELINE -->
                <div id="lc-pane-timeline" class="lc-pane" style="display: none;">
                    <div class="lc-pane-top">
                        <h4 class="lc-sec-title">Career History</h4>
                        <button type="button" id="lc-btn-toggle-add-event" class="emp-primary-btn lc-sm-btn" style="display: none;" onclick="toggleAddMilestoneForm()">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            <span>Add Milestone</span>
                        </button>
                    </div>

                    <!-- Inline Add Milestone Form -->
                    <form id="lc-add-milestone-form" class="lc-inline-card" style="display: none;" onsubmit="handleAddHistoryMilestone(event)">
                        <div class="lc-form-grid-3">
                            <div class="lc-field">
                                <label>Event Type</label>
                                <select id="lc-ev-type" class="input-control">
                                    <option value="promotion">Promotion / Role Change</option>
                                    <option value="increment">Salary Increment (HR Only)</option>
                                    <option value="salary_revision">Salary Revision / Reduction (HR Only)</option>
                                    <option value="transfer">Department Transfer</option>
                                    <option value="status_change">Status Change</option>
                                    <option value="appreciation">Appreciation / Award</option>
                                    <option value="warning">Formal Warning</option>
                                    <option value="joined">Joining Record</option>
                                    <option value="other">Other Milestone</option>
                                </select>
                            </div>
                            <div class="lc-field">
                                <label>Effective Date</label>
                                <input type="date" id="lc-ev-date" class="input-control" required>
                            </div>
                            <div class="lc-field">
                                <label>Milestone Title</label>
                                <input type="text" id="lc-ev-title" class="input-control" placeholder="e.g. Promoted to Senior Producer" required>
                            </div>
                        </div>
                        <div class="lc-form-grid-2" style="margin-top: 10px;">
                            <div class="lc-field">
                                <label>Previous Value <span class="lc-opt">(Optional)</span></label>
                                <input type="text" id="lc-ev-old" class="input-control" placeholder="e.g. Junior Producer / PKR 60,000">
                            </div>
                            <div class="lc-field">
                                <label>New Value <span class="lc-opt">(Optional)</span></label>
                                <input type="text" id="lc-ev-new" class="input-control" placeholder="e.g. Senior Producer / PKR 75,000">
                            </div>
                        </div>
                        <div class="lc-field" style="margin-top: 10px;">
                            <label>Remarks / Reference <span class="lc-opt">(Optional)</span></label>
                            <input type="text" id="lc-ev-remarks" class="input-control" placeholder="e.g. Annual Appraisal 2026 — Approved by Management">
                        </div>
                        <div class="lc-inline-actions">
                            <button type="button" class="btn btn-outline lc-sm-btn" onclick="toggleAddMilestoneForm(false)">Cancel</button>
                            <button type="submit" class="emp-primary-btn lc-sm-btn">Save Milestone</button>
                        </div>
                    </form>

                    <!-- Disciplinary & Track Record Summary Strip -->
                    <div id="lc-disciplinary-strip" class="lc-disc-strip" style="display: none;"></div>

                    <!-- Vertical Timeline -->
                    <div id="lc-timeline-list" class="lc-timeline"></div>
                </div>

                <!-- TAB 2: OFFICIAL LETTERS -->
                <div id="lc-pane-letters" class="lc-pane" style="display: none;">
                    <form id="lc-letter-form" class="lc-letter-card" onsubmit="handleGenerateEmployeeLetter(event)">
                        <!-- Compact Segmented Letter Type Switcher -->
                        <div class="lc-letter-seg" id="lc-letter-type-cards">
                            <label class="lc-seg-item active" data-type="experience">
                                <input type="radio" name="lc_letter_type" value="experience" checked onchange="handleLetterTypeChange('experience')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
                                <span>Experience Certificate</span>
                            </label>
                            <label class="lc-seg-item" data-type="internship">
                                <input type="radio" name="lc_letter_type" value="internship" onchange="handleLetterTypeChange('internship')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                                <span>Internship Certificate</span>
                            </label>
                            <label class="lc-seg-item" data-type="relieving">
                                <input type="radio" name="lc_letter_type" value="relieving" onchange="handleLetterTypeChange('relieving')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                <span>Relieving &amp; Clearance</span>
                            </label>
                        </div>

                        <div class="lc-letter-fields">
                            <div class="lc-form-grid-3">
                                <div class="lc-field">
                                    <label>Joining Date</label>
                                    <input type="date" id="lc-lt-join" class="input-control lc-inp">
                                </div>
                                <div class="lc-field">
                                    <label>Last Working Day</label>
                                    <input type="date" id="lc-lt-exit" class="input-control lc-inp">
                                </div>
                                <div class="lc-field">
                                    <label>Issue Date</label>
                                    <input type="date" id="lc-lt-issue" class="input-control lc-inp" required>
                                </div>
                            </div>

                            <div class="lc-form-grid-2">
                                <div class="lc-field">
                                    <label>Designation</label>
                                    <input type="text" id="lc-lt-desig" class="input-control lc-inp" placeholder="e.g. Senior Producer" required>
                                </div>
                                <div class="lc-field">
                                    <label>Department</label>
                                    <input type="text" id="lc-lt-dept" class="input-control lc-inp" placeholder="e.g. Programming">
                                </div>
                            </div>

                            <div class="lc-form-grid-2">
                                <div class="lc-field">
                                    <label>Signatory</label>
                                    <input type="text" id="lc-lt-sig-name" class="input-control lc-inp" placeholder="e.g. Mukhtar Ahmed" required>
                                </div>
                                <div class="lc-field">
                                    <label>Signatory Title</label>
                                    <input type="text" id="lc-lt-sig-title" class="input-control lc-inp" placeholder="e.g. Director HR / Legal" required>
                                </div>
                            </div>

                            <div class="lc-field">
                                <label>Conduct Remark</label>
                                <textarea id="lc-lt-conduct" class="input-control lc-textarea" rows="2"></textarea>
                            </div>
                        </div>

                        <div class="lc-letter-footer">
                            <span id="lc-letter-ref-preview" class="lc-ref-preview">Auto Ref: DP/HR/EXP/<?= date('Y') ?>/•••</span>
                            <button type="submit" id="lc-btn-issue-letter" class="emp-primary-btn lc-sm-btn">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                <span>Generate &amp; Print</span>
                            </button>
                        </div>
                    </form>

                    <div class="lc-archive-head">
                        <h4 class="lc-sec-title">Issued Letters</h4>
                        <span id="lc-letters-archive-count" class="lc-archive-pill">0</span>
                    </div>
                    <div id="lc-letters-list" class="lc-letters-list"></div>
                </div>

                <!-- TAB 3: OFFBOARDING & EXIT / REHIRE -->
                <div id="lc-pane-offboarding" class="lc-pane" style="display: none;">
                    <!-- Live Financial & Dues Clearance Check -->
                    <div id="lc-clearance-banner" class="lc-clearance-grid"></div>

                    <!-- Offboarding / Exit Record Form -->
                    <form id="lc-offboard-form" class="lc-inline-card" onsubmit="handleOffboardEmployeeSubmit(event)">
                        <div class="lc-pane-top" style="margin-bottom: 10px;">
                            <h4 id="lc-offboard-heading" class="lc-sec-title">Offboard Employee</h4>
                        </div>

                        <div class="lc-form-grid-3">
                            <div class="lc-field">
                                <label>Separation Type</label>
                                <select id="lc-off-status" class="input-control">
                                    <option value="resigned">Resigned</option>
                                    <option value="internship_completed">Internship Completed</option>
                                    <option value="contract_ended">Contract Ended</option>
                                    <option value="terminated">Terminated</option>
                                    <option value="absconded">Absconded</option>
                                </select>
                            </div>
                            <div class="lc-field">
                                <label>Last Working Day</label>
                                <input type="date" id="lc-off-date" class="input-control" required>
                            </div>
                            <div class="lc-field">
                                <label>Rehire Eligibility</label>
                                <select id="lc-off-rehire" class="input-control">
                                    <option value="1">Eligible for Rehire</option>
                                    <option value="0">Not Eligible for Rehire</option>
                                </select>
                            </div>
                        </div>

                        <div class="lc-field" style="margin-top: 10px;">
                            <label>Exit Reason / Handover Notes</label>
                            <textarea id="lc-off-reason" class="input-control" rows="2" placeholder="e.g. Resigned for higher studies — completed 30-day notice and handover smoothly."></textarea>
                        </div>

                        <div class="lc-checklist-box">
                            <div class="lc-checklist-title">Clearance Verification</div>
                            <label class="lc-check-row">
                                <input type="checkbox" id="lc-clr-equipment">
                                <span>Company equipment, ID card &amp; studio assets returned</span>
                            </label>
                            <label class="lc-check-row">
                                <input type="checkbox" id="lc-clr-settlement">
                                <span>Full &amp; final payroll / loan settlement cleared</span>
                            </label>
                            <div class="lc-field" style="margin-top: 8px;">
                                <input type="text" id="lc-clr-notes" class="input-control" placeholder="Clearance remarks (optional, e.g. Laptop & access card handed to IT)">
                            </div>
                        </div>

                        <div class="lc-inline-actions">
                            <button type="submit" id="lc-btn-offboard-submit" class="lc-danger-btn">Confirm Offboarding</button>
                        </div>
                    </form>

                    <!-- Rehire Card (Shown only when employee is already offboarded) -->
                    <form id="lc-rehire-form" class="lc-rehire-card" style="display: none;" onsubmit="handleRehireEmployeeSubmit(event)">
                        <div class="lc-pane-top" style="margin-bottom: 10px;">
                            <h4 class="lc-sec-title" style="color: #047857;">Rehire to Active Staff</h4>
                        </div>
                        <div class="lc-form-grid-3">
                            <div class="lc-field">
                                <label>Rehire Effective Date</label>
                                <input type="date" id="lc-rh-date" class="input-control" required>
                            </div>
                            <div class="lc-field">
                                <label>Designation</label>
                                <input type="text" id="lc-rh-desig" class="input-control" placeholder="Current or new designation">
                            </div>
                            <div class="lc-field">
                                <label>Employment Type</label>
                                <select id="lc-rh-type" class="input-control">
                                    <option value="full_time">Full-Time</option>
                                    <option value="contract">Contractual</option>
                                    <option value="probation">Probation</option>
                                    <option value="internship">Internship</option>
                                    <option value="part_time">Part-Time</option>
                                </select>
                            </div>
                        </div>
                        <div class="lc-form-grid-2" style="margin-top: 10px; align-items: end;">
                            <div class="lc-field">
                                <label>Rehire Remarks</label>
                                <input type="text" id="lc-rh-remarks" class="input-control" placeholder="e.g. Rejoined Production Desk">
                            </div>
                            <label class="lc-check-row" style="padding-bottom: 6px;">
                                <input type="checkbox" id="lc-rh-login" checked>
                                <span>Re-enable portal login (if email exists)</span>
                            </label>
                        </div>
                        <div class="lc-inline-actions">
                            <button type="submit" class="emp-primary-btn lc-sm-btn">Rehire to Active Staff</button>
                        </div>
                    </form>

                    <!-- Subtle Archive Strip for Duplicate / Mistake Records Only -->
                    <div id="lc-archive-strip" style="display: none; margin-top: 14px; padding: 10px 14px; border-radius: 9px; border: 1px dashed var(--border-color); background: var(--bg-card-elevated); align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                        <span style="font-size: 12px; color: var(--text-muted);">Duplicate or mistake profile? Archive without erasing historical data.</span>
                        <button type="button" class="emp-act-btn emp-act-purge" onclick="handleArchiveEmployeeFromLifecycle()">Archive Record</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: EDIT MONTHLY PAYROLL ITEM -->
    <div id="edit-payroll-modal" class="modal-overlay">
        <div class="modal-card modal-card-lg" style="max-width: 740px;">
            <div class="modal-header" style="padding: 14px 20px;">
                <div>
                    <h3 style="display: flex; align-items: center; gap: 8px; margin: 0; font-size: 16px; font-weight: 800;">💵 Adjust Monthly Payroll &amp; Deductions</h3>
                    <p id="edit-payroll-subtitle" style="font-size: 12px; color: var(--text-muted); margin: 2px 0 0 0;">Update earnings, CTS food bills, advance/loans, fines, taxes, and payout status.</p>
                </div>
                <button type="button" class="modal-close" onclick="closeModal('edit-payroll-modal')">&times;</button>
            </div>
            <form id="edit-payroll-form" onsubmit="handleSavePayrollItem(event)">
                <input type="hidden" id="edit-pr-employee-id">
                <input type="hidden" id="edit-pr-salary-month">
                <input type="hidden" id="edit-pr-working-days">
                <input type="hidden" id="edit-pr-present-days">
                <input type="hidden" id="edit-pr-approved-leaves">
                <input type="hidden" id="edit-pr-unpaid-leaves">
                <input type="hidden" id="edit-pr-duty-hours">

                <div class="modal-body" style="padding: 14px 20px; max-height: 66vh; overflow-y: auto; display: flex; flex-direction: column; gap: 12px;">
                    <!-- Employee Summary Bar -->
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; background: var(--bg-card-elevated); padding: 9px 14px; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                        <div id="edit-pr-emp-display" style="font-size: 14px; font-weight: 800; color: var(--text-main);">Employee</div>
                        <div id="edit-pr-month-display" style="display: inline-block; padding: 2px 9px; border-radius: 10px; background: rgba(16, 185, 129, 0.12); color: #047857; border: 1px solid rgba(16, 185, 129, 0.25); font-size: 11px; font-weight: 800; white-space: nowrap;">Month: 2026-12</div>
                    </div>

                    <!-- Section 1: Earnings & Additions (Emerald Accent) -->
                    <div style="background: var(--bg-card); border: 1px solid rgba(16, 185, 129, 0.24); border-left: 3px solid #059669; border-radius: var(--radius-md); padding: 12px 14px;">
                        <div style="font-size: 11px; font-weight: 800; color: #047857; text-transform: uppercase; letter-spacing: 0.45px; margin-bottom: 10px; display: flex; align-items: center; gap: 6px;">
                            <span>💼</span>
                            <span>Earnings &amp; Additions (+)</span>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 10px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Gross Salary (PKR)</label>
                                <input type="number" id="edit-pr-basic-salary" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; font-weight: 800; color: var(--text-main);">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Fuel / Travel / Mobile</label>
                                <input type="number" id="edit-pr-fuel" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; color: #059669; font-weight: 600;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Incentive (PKR)</label>
                                <input type="number" id="edit-pr-incentive" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; color: #059669; font-weight: 600;">
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 10px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Bonus (PKR)</label>
                                <input type="number" id="edit-pr-bonus" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; color: #059669; font-weight: 600;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Bonus / Incentive Note</label>
                                <input type="text" id="edit-pr-bonus-reason" class="input-control" placeholder="e.g. Eid Bonus, Target achieved" style="width: 100%;">
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: Deductions & Taxes (Crimson Accent) -->
                    <div style="background: var(--bg-card); border: 1px solid rgba(239, 68, 68, 0.24); border-left: 3px solid #dc2626; border-radius: var(--radius-md); padding: 12px 14px;">
                        <div style="font-size: 11px; font-weight: 800; color: #b91c1c; text-transform: uppercase; letter-spacing: 0.45px; margin-bottom: 10px; display: flex; align-items: center; gap: 6px;">
                            <span>📉</span>
                            <span>Deductions &amp; Taxes (−)</span>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 10px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" id="edit-pr-unpaid-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Unpaid Leaves (PKR)</label>
                                <input type="number" id="edit-pr-unpaid-deduction" class="input-control" step="any" min="0" placeholder="0" oninput="handleUnpaidDeductionManualInput()" style="width: 100%; color: #dc2626; font-weight: 700;">
                                <label style="display: inline-flex; align-items: center; gap: 5px; cursor: pointer; font-size: 11px; font-weight: 600; color: #059669; user-select: none; margin-top: 4px;">
                                    <input type="checkbox" id="edit-pr-waive-unpaid" onchange="toggleWaiveUnpaidDeduction()" style="width: 14px; height: 14px; accent-color: #10b981; cursor: pointer;">
                                    <span>Waive deduction</span>
                                </label>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Advance Salary (PKR)</label>
                                <input type="number" id="edit-pr-advance" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; color: #dc2626; font-weight: 600;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Loan Deduction (PKR)</label>
                                <input type="number" id="edit-pr-loan" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; color: #dc2626; font-weight: 600;">
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 10px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">🍽️ Food Bills — CTS</label>
                                <input type="number" id="edit-pr-food-bills" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; color: #dc2626; font-weight: 700;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">WHT / Tax (PKR)</label>
                                <input type="number" id="edit-pr-wht" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; color: #d97706; font-weight: 600;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Fines / Penalties</label>
                                <input type="number" id="edit-pr-fines" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; color: #dc2626; font-weight: 600;">
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Other Deductions</label>
                                <input type="number" id="edit-pr-deductions" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Fine Reason</label>
                                <input type="text" id="edit-pr-fine-reason" class="input-control" placeholder="e.g. Late arrival" style="width: 100%;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Deduction Reason</label>
                                <input type="text" id="edit-pr-deduction-reason" class="input-control" placeholder="e.g. Special adjustment" style="width: 100%;">
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Disbursal & Audit Notes (Blue Accent) -->
                    <div style="background: var(--bg-card); border: 1px solid rgba(37, 99, 235, 0.22); border-left: 3px solid #2563eb; border-radius: var(--radius-md); padding: 12px 14px;">
                        <div style="font-size: 11px; font-weight: 800; color: #1d4ed8; text-transform: uppercase; letter-spacing: 0.45px; margin-bottom: 10px; display: flex; align-items: center; gap: 6px;">
                            <span>🏛️</span>
                            <span>Disbursal &amp; Audit Details</span>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Payment Status</label>
                                <select id="edit-pr-payment-status" class="input-control" style="width: 100%; font-weight: 700;" onchange="onPayrollModalStatusChange()">
                                    <option value="draft">⏳ Draft (Pending)</option>
                                    <option value="approved">🔵 Approved</option>
                                    <option value="paid">✅ Disbursed / Paid</option>
                                </select>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Payment Date</label>
                                <input type="date" id="edit-pr-payment-date" class="input-control" style="width: 100%;">
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Paid Amount (PKR)</label>
                                <input type="number" id="edit-pr-paid-amount" class="input-control" step="any" min="0" placeholder="0" oninput="calculatePayrollModalTotals()" style="width: 100%; font-weight: 700;">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px; font-weight: 700; white-space: nowrap;">Payment Method</label>
                                <select id="edit-pr-payment-method" class="input-control" style="width: 100%; font-weight: 600;">
                                    <option value="Bank Transfer">🏦 Bank Transfer</option>
                                    <option value="Cheque">📜 Cheque</option>
                                    <option value="Cash">💵 Cash</option>
                                    <option value="Other">🏛️ Other</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label" style="font-size: 11px; font-weight: 700;">Increment / Audit Remarks</label>
                            <textarea id="edit-pr-remarks" class="input-control" rows="2" placeholder="e.g. Annual increment effective this month..." style="width: 100%; resize: vertical;"></textarea>
                        </div>
                    </div>
                </div>

                <!-- Pinned Live Summary Strip (Always Visible Above Footer!) -->
                <div style="background: linear-gradient(90deg, rgba(16, 185, 129, 0.06) 0%, rgba(37, 99, 235, 0.06) 100%); border-top: 1px solid var(--border-color); padding: 10px 20px;">
                    <div style="display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; text-align: center;">
                        <div>
                            <div style="font-size: 10px; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">Additions (+)</div>
                            <div id="modal-calc-additions" style="font-size: 14px; font-weight: 800; color: #059669; font-variant-numeric: tabular-nums;">PKR 0</div>
                        </div>
                        <div>
                            <div style="font-size: 10px; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">Deductions (−)</div>
                            <div id="modal-calc-deductions" style="font-size: 14px; font-weight: 800; color: #dc2626; font-variant-numeric: tabular-nums;">PKR 0</div>
                        </div>
                        <div>
                            <div style="font-size: 10px; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">Net Salary</div>
                            <div id="modal-calc-net" style="font-size: 15px; font-weight: 800; color: var(--primary); font-variant-numeric: tabular-nums;">PKR 0</div>
                        </div>
                        <div>
                            <div style="font-size: 10px; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">Payable</div>
                            <div id="modal-calc-payable" style="font-size: 15px; font-weight: 800; color: #d97706; font-variant-numeric: tabular-nums;">PKR 0</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer" style="padding: 12px 20px;">
                    <button type="button" class="btn btn-outline" onclick="closeModal('edit-payroll-modal')">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="padding: 9px 24px; font-weight: 700;">💾 Save Payroll Adjustment</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: UPDATE PASSWORD -->
    <div id="password-modal" class="modal-overlay">
        <div class="modal-card" style="max-width: 440px;">
            <div class="modal-header">
                <h3>🔑 Update Employee Password</h3>
                <button type="button" class="btn-modal-close" onclick="closeModal('password-modal')">✕</button>
            </div>
            <form id="update-password-form" onsubmit="handlePasswordSubmit(event)">
                <input type="hidden" id="pwd-emp-id">
                <div class="modal-body">
                    <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 12px;">
                        Set a new login password for <strong id="pwd-emp-name-label" style="color: var(--primary);">Employee</strong>:
                    </p>
                    <div class="form-group">
                        <div class="pwd-label-row">
                            <label class="form-label" for="pwd-new-password" style="margin: 0;">New Password <span style="color: #ef4444;">*</span></label>
                            <div class="pwd-label-actions">
                                <button type="button" class="pwd-inline-link" onclick="autoGenerateEmployeePassword('pwd-new-password', 'pwd-modal-strength')" title="Generate a strong random password">Generate</button>
                                <button type="button" class="pwd-inline-link pwd-copy-link" id="pwd-new-password-copy-btn" style="display: none;" onclick="copyEmployeePassword('pwd-new-password')" title="Copy password">Copy</button>
                            </div>
                        </div>
                        <input type="text" id="pwd-new-password" class="input-control" placeholder="Min 8 chars (letters &amp; numbers)" oninput="updatePasswordStrengthUI('pwd-new-password', 'pwd-modal-strength')" required>
                        <div id="pwd-modal-strength" class="pwd-strength-wrap" style="display: none;"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('password-modal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Password</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: EMPLOYEE MY PROFILE & ACCOUNT SETTINGS -->
    <div id="my-profile-modal" class="modal-overlay">
        <style>
            #my-profile-modal .mp-card {
                width: 100%;
                max-width: 520px;
                max-height: calc(100dvh - 28px);
                display: flex;
                flex-direction: column;
                border-radius: 16px;
                overflow: hidden;
            }
            #my-profile-modal .mp-form {
                display: flex;
                flex-direction: column;
                flex: 1;
                min-height: 0;
                overflow: hidden;
            }
            #my-profile-modal .mp-body {
                padding: 18px 20px;
                display: flex;
                flex-direction: column;
                gap: 14px;
                overflow-y: auto;
                overflow-x: hidden;
                flex: 1;
                min-height: 0;
                scrollbar-width: thin;
            }
            #my-profile-modal .mp-avatar-card {
                display: flex;
                align-items: center;
                gap: 14px;
                padding: 13px 14px;
                background: var(--bg-card-elevated);
                border: 1px solid var(--border-color);
                border-radius: 12px;
                min-width: 0;
            }
            #my-profile-modal .mp-grid-2 {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                gap: 12px;
            }
            #my-profile-modal .mp-field {
                margin: 0;
                min-width: 0;
            }
            #my-profile-modal .mp-field .form-label {
                font-size: 11px;
                font-weight: 800;
                letter-spacing: 0.03em;
                margin-bottom: 5px;
                display: block;
            }
            #my-profile-modal .mp-field .input-control {
                width: 100%;
                min-width: 0;
                box-sizing: border-box;
                height: 38px;
                padding: 0 11px;
                border-radius: 9px;
                font-size: 13px;
            }
            #my-profile-modal .mp-sec-box {
                padding: 13px 14px;
                background: var(--bg-card-elevated);
                border: 1px solid var(--border-color);
                border-radius: 12px;
            }
            #my-profile-modal .mp-footer {
                padding: 13px 20px;
                background: var(--bg-card-elevated);
                border-top: 1px solid var(--border-color);
                display: flex;
                align-items: center;
                justify-content: flex-end;
                gap: 8px;
                flex-shrink: 0;
            }
            @media (max-width: 560px) {
                #my-profile-modal {
                    padding: 10px !important;
                    align-items: center !important;
                }
                #my-profile-modal .mp-card {
                    max-height: calc(100dvh - 20px);
                    border-radius: 14px;
                }
                #my-profile-modal .mp-body {
                    padding: 14px;
                    gap: 12px;
                }
                #my-profile-modal .mp-grid-2 {
                    grid-template-columns: minmax(0, 1fr);
                    gap: 10px;
                }
                #my-profile-modal .mp-avatar-card {
                    padding: 11px 12px;
                    gap: 12px;
                }
                #my-profile-modal .mp-footer {
                    padding: 11px 14px;
                }
                #my-profile-modal .mp-footer .btn-primary {
                    flex: 1;
                }
            }
        </style>
        <div class="modal-card mp-card">
            <div class="modal-header" style="padding: 15px 18px; background: var(--bg-card-elevated); border-bottom: 1px solid var(--border-color); flex-shrink: 0;">
                <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                    <div style="width: 36px; height: 36px; border-radius: 10px; background: rgba(16, 185, 129, 0.14); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">👤</div>
                    <div style="min-width: 0;">
                        <h3 style="margin: 0; font-size: 15.5px; font-weight: 800; color: var(--text-main); line-height: 1.2;">My Profile &amp; Settings</h3>
                        <p style="margin: 2px 0 0 0; font-size: 11.5px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">Account details, photo &amp; password</p>
                    </div>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('my-profile-modal')">✕</button>
            </div>
            <form id="my-profile-form" class="mp-form" onsubmit="handleMyProfileSubmit(event)">
                <div class="modal-body mp-body">
                    <!-- Avatar Upload & Live Preview Section -->
                    <div class="mp-avatar-card">
                        <div id="my-profile-avatar-preview" class="user-avatar" style="width: 58px; height: 58px; font-size: 22px; flex-shrink: 0; background-color: var(--primary); color: #ffffff; background-size: cover; background-position: center; border: 2.5px solid var(--primary); box-shadow: 0 3px 10px rgba(0,0,0,0.08);">👤</div>
                        <div style="flex: 1; min-width: 0;">
                            <div style="font-size: 12.5px; font-weight: 800; color: var(--text-main); line-height: 1.2;">Profile Photo</div>
                            <div style="font-size: 11px; color: var(--text-muted); margin: 2px 0 8px;">JPG, PNG or WebP · Max 500 KB</div>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <label class="btn btn-outline" style="padding: 4px 10px; font-size: 11.5px; font-weight: 700; border-radius: 7px; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; margin: 0;">
                                    📷 <span id="my-profile-avatar-upload-label">Upload</span>
                                    <input type="file" id="my-profile-avatar-file" accept="image/*" style="display: none;" onchange="handleMyProfilePhotoSelect(this)">
                                </label>
                                <button type="button" id="my-profile-avatar-remove-btn" class="btn btn-outline" style="display: none; padding: 4px 9px; font-size: 11.5px; font-weight: 700; border-radius: 7px; color: #ef4444; border-color: rgba(239, 68, 68, 0.3);" onclick="handleRemoveMyProfilePhoto()">
                                    🗑️ Remove
                                </button>
                            </div>
                            <input type="hidden" id="my-profile-avatar-base64">
                            <input type="hidden" id="my-profile-avatar-action" value="keep">
                        </div>
                    </div>

                    <!-- Personal Information -->
                    <div class="form-group mp-field">
                        <label for="my-profile-name" class="form-label">FULL NAME *</label>
                        <input type="text" id="my-profile-name" class="input-control" required placeholder="Your full name">
                    </div>

                    <div class="form-group mp-field">
                        <label for="my-profile-email" class="form-label">OFFICIAL EMAIL ADDRESS *</label>
                        <input type="email" id="my-profile-email" class="input-control" required placeholder="your.email@discoverpakistan.tv" autocomplete="username">
                    </div>

                    <div class="mp-grid-2">
                        <div class="form-group mp-field">
                            <label for="my-profile-designation" class="form-label">DESIGNATION / TITLE</label>
                            <input type="text" id="my-profile-designation" class="input-control" placeholder="e.g. Video Editor" autocomplete="organization-title">
                        </div>
                        <div class="form-group mp-field">
                            <label for="my-profile-dept-team" class="form-label">DEPARTMENT &amp; TEAM</label>
                            <input type="text" id="my-profile-dept-team" class="input-control" readonly disabled style="background: var(--bg-hover); opacity: 0.85; font-size: 12px;" autocomplete="off">
                        </div>
                    </div>

                    <!-- Optional Password Update (Clean Modern Single-Field Pattern) -->
                    <div class="mp-sec-box">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px;">
                            <span style="font-size: 11.5px; font-weight: 800; color: var(--text-main); letter-spacing: 0.02em;">CHANGE PASSWORD <small style="font-weight: 500; color: var(--text-muted); text-transform: none;">(Optional)</small></span>
                            <div class="pwd-label-actions">
                                <button type="button" class="pwd-inline-link" onclick="autoGenerateEmployeePassword('my-profile-new-password', 'my-profile-pwd-strength')" title="Generate a strong password">Generate</button>
                                <button type="button" class="pwd-inline-link pwd-copy-link" id="my-profile-new-password-copy-btn" style="display: none;" onclick="copyEmployeePassword('my-profile-new-password', this)" title="Copy password">Copy</button>
                            </div>
                        </div>
                        <div class="password-input-wrapper" style="position: relative; width: 100%; display: flex; align-items: center;">
                            <input type="password" id="my-profile-new-password" class="input-control" placeholder="Enter new password (leave blank to keep current)" autocomplete="new-password" oninput="updatePasswordStrengthUI('my-profile-new-password', 'my-profile-pwd-strength')" style="width: 100%; padding-right: 38px; box-sizing: border-box;">
                            <button type="button" class="btn-eye-toggle" onclick="togglePasswordInputVisibility('my-profile-new-password', this)" title="Show/Hide Password" aria-label="Toggle password visibility">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                        <div id="my-profile-pwd-strength" class="pwd-strength-wrap" style="display: none; margin-top: 8px;"></div>
                    </div>
                </div>
                <div class="modal-footer mp-footer">
                    <button type="button" class="btn btn-outline" style="border-radius: 9px; padding: 8px 15px;" onclick="closeModal('my-profile-modal')">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="border-radius: 9px; padding: 8px 18px; font-weight: 700;">💾 Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: ROLE & ACCESS DELEGATION (ADMIN / HOD ONLY) -->
    <div id="permissions-modal" class="modal-overlay">
        <div class="modal-card perm-modal-card" style="max-width: 660px;">
            <div class="modal-header perm-modal-header">
                <h3>Role &amp; Permissions</h3>
                <button type="button" class="btn-modal-close" onclick="closeModal('permissions-modal')" aria-label="Close">✕</button>
            </div>
            <form id="permissions-form" onsubmit="handleSavePermissionsSubmit(event)">
                <input type="hidden" id="perm-emp-id">
                <div class="modal-body perm-modal-body">
                    <!-- Employee Info Banner -->
                    <div class="perm-emp-banner">
                        <div id="perm-emp-avatar" class="user-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0; background-color: var(--primary); color: #ffffff; background-size: cover; background-position: center; border: 2px solid rgba(0, 179, 0, 0.28);">A</div>
                        <div style="flex: 1; overflow: hidden; min-width: 0;">
                            <div id="perm-emp-name" style="font-weight: 800; font-size: 14px; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">Employee Name</div>
                            <div id="perm-emp-meta" style="font-size: 11.5px; color: var(--text-muted); margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">Designation · Department · Team</div>
                        </div>
                    </div>

                    <!-- Role Preset Custom Picker -->
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="shift-field-label" for="perm-role-picker-btn">Organizational Role Preset *</label>
                        <div class="searchable-dropdown-wrapper" id="perm-role-picker-wrapper" style="position: relative;">
                            <input type="hidden" id="perm-role-select" value="employee">
                            <button type="button" id="perm-role-picker-btn" class="input-control dept-picker-btn perm-role-picker-btn" onclick="togglePermRoleDropdown(event)">
                                <span class="dept-picker-left">
                                    <span id="perm-role-picker-dot" class="perm-role-dot"></span>
                                    <span class="perm-role-picker-text">
                                        <span id="perm-role-picker-label" class="perm-role-picker-title">Staff Member</span>
                                        <span id="perm-role-picker-sub" class="perm-role-picker-sub">Standard Daily Worksheet</span>
                                    </span>
                                </span>
                                <svg class="dept-picker-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div id="perm-role-dropdown-menu" class="searchable-dropdown-menu dept-floating-menu perm-role-menu" style="display: none;">
                                <div id="perm-role-dropdown-list" class="dept-menu-list perm-role-list"></div>
                            </div>
                        </div>
                        <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 5px; line-height: 1.35;">
                            Selecting a preset applies recommended permissions below. You can fine-tune individual toggles.
                        </small>
                    </div>

                    <!-- Granular Permission Toggles Matrix -->
                    <div>
                        <div class="perm-section-head">
                            <span class="shift-field-label" style="margin: 0;">Delegated Capabilities</span>
                            <span style="font-size: 11px; color: var(--text-muted);">Fine-tune below</span>
                        </div>

                        <div class="perm-cards-grid">
                            <!-- Perm 1: Assign Tasks -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-assign-tasks">
                                <div>
                                    <strong>Assign New Tasks</strong>
                                    <span>Create and assign work tasks and deliverables to employees.</span>
                                </div>
                            </label>

                            <!-- Perm 2: Edit & Delete Tasks -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-edit-tasks">
                                <div>
                                    <strong>Edit &amp; Delete Tasks</strong>
                                    <span>Modify task instructions, reassign staff, and remove tasks.</span>
                                </div>
                            </label>

                            <!-- Perm 3: Lock & Unlock Sheets -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-unlock-sheets">
                                <div>
                                    <strong>Lock &amp; Unlock Sheets</strong>
                                    <span>Lock or reopen worksheets and edit team entries (cannot mark HOD check).</span>
                                </div>
                            </label>

                            <!-- Perm 4: Inspect Other Sheets -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-inspect-sheets">
                                <div>
                                    <strong>Inspect Other Sheets</strong>
                                    <span>Use Employee Inspector to view worksheets (printing requires HOD check).</span>
                                </div>
                            </label>

                            <!-- Perm 5: Log Quality Mistakes -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-log-mistakes">
                                <div>
                                    <strong>Log Quality Mistakes</strong>
                                    <span>Record defect notes, quality errors, and penalty points on team sheets.</span>
                                </div>
                            </label>

                            <!-- Perm 6: Print Unverified Sheets -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-print-unverified-sheets">
                                <div>
                                    <strong>Print Unverified Sheets</strong>
                                    <span>Bypass HOD verification check and print worksheets before approval.</span>
                                </div>
                            </label>

                            <!-- Perm 7: View Matrix Reports -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-view-reports">
                                <div>
                                    <strong>Matrix Analytics &amp; Reports</strong>
                                    <span>Access Matrix Reports to monitor team outputs and statistics.</span>
                                </div>
                            </label>

                            <!-- Perm 8: View Live Attendance -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-view-attendance">
                                <div>
                                    <strong>Live Attendance Board</strong>
                                    <span>Access live shift roster to monitor active duty timers.</span>
                                </div>
                            </label>

                            <!-- Perm 9: Manage Employees -->
                            <label class="perm-checkbox-card perm-card-wide">
                                <input type="checkbox" id="perm-can-manage-employees">
                                <div>
                                    <strong>Manage Employees &amp; Directory</strong>
                                    <span>Access Staff Directory, add new staff, and configure team members.</span>
                                </div>
                            </label>
                        </div>

                        <div style="display: flex; align-items: center; justify-content: space-between; margin: 16px 0 8px; padding-top: 12px; border-top: 1px solid var(--border-color);">
                            <span class="shift-field-label" style="margin: 0;">Media &amp; Handover Desks</span>
                            <span style="font-size: 11px; color: var(--text-muted);">Per-user broadcast desk access</span>
                        </div>

                        <div class="perm-cards-grid">
                            <!-- Media 1: Dispatch Programming -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-dispatch-programming">
                                <div>
                                    <strong>Dispatch Programming</strong>
                                    <span>Access Programming Handover and dispatch content to Digital.</span>
                                </div>
                            </label>

                            <!-- Media 2: Dispatch Newsroom -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-dispatch-newsroom">
                                <div>
                                    <strong>Dispatch Newsroom</strong>
                                    <span>Access Newsroom Handover and dispatch breaking/bulletin stories.</span>
                                </div>
                            </label>

                            <!-- Media 3: File Documentaries -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-manage-documentaries">
                                <div>
                                    <strong>File Documentaries</strong>
                                    <span>Access Documentaries Desk and submit or update documentary entries.</span>
                                </div>
                            </label>

                            <!-- Media 4: Fresh Programs Desk -->
                            <label class="perm-checkbox-card">
                                <input type="checkbox" id="perm-can-access-fresh-programs">
                                <div>
                                    <strong>Fresh Programs Desk</strong>
                                    <span>Access Fresh Programs production pipeline regardless of department.</span>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer perm-modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('permissions-modal')">Cancel</button>
                    <button type="submit" class="emp-primary-btn">Save Permissions</button>
                </div>
            </form>
        </div>
    </div>


    <!-- MODAL: ADMIN ADJUST SHIFT & DUTY HOURS -->
    <div id="admin-shift-modal" class="modal-overlay">
        <div class="modal-card shift-modal-card" style="max-width: 480px;">
            <div class="modal-header shift-modal-header">
                <h3>Edit Shift Attendance</h3>
                <button type="button" class="btn-modal-close" onclick="closeModal('admin-shift-modal')" aria-label="Close">✕</button>
            </div>
            <form id="admin-shift-form" onsubmit="handleAdminSaveShiftSubmit(event)">
                <input type="hidden" id="admin-shift-emp-id">
                <input type="hidden" id="admin-shift-date">
                <div class="modal-body shift-modal-body">
                    <!-- Employee + Date Summary Bar -->
                    <div class="shift-emp-bar">
                        <div class="shift-emp-bar-left">
                            <div id="admin-shift-modal-avatar" class="shift-emp-avatar">A</div>
                            <div class="shift-emp-info">
                                <h4 id="admin-shift-modal-emp-name">Employee Name</h4>
                                <p id="admin-shift-modal-meta">Designation</p>
                            </div>
                        </div>
                        <span id="admin-shift-modal-date-label" class="shift-date-chip">YYYY-MM-DD</span>
                    </div>

                    <!-- Day Schedule & Status -->
                    <div class="form-group shift-field-group">
                        <label class="shift-field-label" for="admin-shift-day-type">Day Status</label>
                        <select id="admin-shift-day-type" class="input-control shift-select" onchange="handleAdminShiftDayTypeChange()">
                            <option value="working">Normal Working Shift</option>
                            <option value="short_leave">Short Leave</option>
                            <option value="half_day">Half Day Leave</option>
                            <option value="absent">Absent</option>
                            <option value="swapped_off">Swapped Weekly Off</option>
                            <option value="alt_off">Alternate Day Off</option>
                            <option value="holiday">Scheduled Day Off</option>
                        </select>
                    </div>

                    <!-- Conditional Reason / Notes -->
                    <div id="admin-shift-reason-group" class="form-group shift-field-group" style="display: none;">
                        <label id="admin-shift-reason-label" class="shift-field-label" for="admin-shift-holiday-reason">Notes</label>
                        <input type="text" id="admin-shift-holiday-reason" class="input-control" placeholder="Add note...">
                        <small id="admin-shift-reason-hint" class="shift-hint-text"></small>
                    </div>

                    <!-- Check-In & Check-Out Side-by-Side -->
                    <div id="admin-shift-times-section">
                        <div class="shift-times-grid">
                            <div class="shift-time-col">
                                <label class="shift-field-label" for="admin-shift-in-time">Check-In</label>
                                <input type="text" id="admin-shift-in-time" class="input-control shift-time-input" placeholder="09:00 AM" autocomplete="off">
                                <div class="shift-preset-row">
                                    <button type="button" class="shift-preset-chip" onclick="setShiftTimePreset('in', 'now')">Now</button>
                                    <button type="button" class="shift-preset-chip" onclick="setShiftTimePreset('in', '09:00 AM')">9:00 AM</button>
                                    <button type="button" class="shift-preset-chip" onclick="setShiftTimePreset('in', '10:00 AM')">10:00 AM</button>
                                </div>
                            </div>

                            <div class="shift-time-col">
                                <label class="shift-field-label" for="admin-shift-out-time">Check-Out</label>
                                <input type="text" id="admin-shift-out-time" class="input-control shift-time-input" placeholder="On duty..." autocomplete="off">
                                <div class="shift-preset-row">
                                    <button type="button" class="shift-preset-chip" onclick="setShiftTimePreset('out', 'now')">Now</button>
                                    <button type="button" class="shift-preset-chip" onclick="setShiftTimePreset('out', '06:00 PM')">6:00 PM</button>
                                    <button type="button" class="shift-preset-chip" onclick="setShiftTimePreset('out', '07:00 PM')">7:00 PM</button>
                                    <button type="button" class="shift-preset-chip shift-preset-clear" onclick="setShiftTimePreset('out', '')">Clear</button>
                                </div>
                            </div>
                        </div>

                        <!-- Late Arrival & Excusal Card -->
                        <div id="admin-shift-late-section" class="shift-late-card">
                            <div class="shift-late-top">
                                <div class="shift-late-status-group">
                                    <span class="shift-late-title">Late Arrival</span>
                                    <span id="admin-shift-late-badge" class="badge shift-late-badge" style="display: none;"></span>
                                </div>
                                <label for="admin-shift-late-excuse-toggle" class="shift-switch-label">
                                    <span class="shift-switch-text">Excuse Late</span>
                                    <span class="shift-switch">
                                        <input type="checkbox" id="admin-shift-late-excuse-toggle" onchange="toggleAdminShiftExcuseReason(this.checked)">
                                        <span class="shift-switch-slider"></span>
                                    </span>
                                </label>
                            </div>
                            <div id="admin-shift-late-reason-box" style="display: none; margin-top: 10px;">
                                <input type="text" id="admin-shift-late-excuse-reason" class="input-control" autocomplete="off" placeholder="Type excuse here..." style="font-size: 12.5px; padding: 8px 11px;">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer shift-modal-footer">
                    <button type="button" class="btn btn-outline shift-btn-reset" onclick="handleAdminClearShift()" title="Clear check-in and check-out times for this date">
                        Reset Shift
                    </button>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" class="btn btn-outline" onclick="closeModal('admin-shift-modal')">Cancel</button>
                        <button type="submit" class="btn btn-primary" style="padding: 8px 18px; font-weight: 700;">Save Changes</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: ADD DEPARTMENT (HR & ADMIN) -->
    <div id="add-department-modal" class="modal-overlay">
        <div class="modal-card dept-modal-card" style="max-width: 470px;">
            <div class="modal-header dept-modal-header">
                <h3>Add Department</h3>
                <button type="button" class="btn-modal-close" onclick="closeModal('add-department-modal')" aria-label="Close">✕</button>
            </div>
            <form id="add-department-form" onsubmit="handleSaveDepartmentSubmit(event)">
                <div class="modal-body dept-modal-body">
                    <div class="form-group dept-field-group">
                        <label class="shift-field-label" for="add-dept-name">Department Name *</label>
                        <input type="text" id="add-dept-name" class="input-control" placeholder="e.g. Creative Media, Digital, News Room" required>
                    </div>

                    <div class="form-group dept-field-group">
                        <label class="shift-field-label">Head of Department (HOD)</label>
                        <div class="searchable-dropdown-wrapper" id="add-dept-hod-search-wrapper" style="position: relative;">
                            <button type="button" id="add-dept-hod-dropdown-btn" class="input-control dept-picker-btn" onclick="toggleAddDeptHodDropdown()">
                                <span class="dept-picker-left">
                                    <span id="add-dept-hod-avatar" class="dept-hod-mini-avatar" style="display: none;"></span>
                                    <span id="add-dept-hod-selected-name" class="dept-picker-text is-placeholder">No HOD appointed</span>
                                </span>
                                <svg class="dept-picker-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <input type="hidden" id="add-dept-hod" value="">
                            <div id="add-dept-hod-dropdown-menu" class="searchable-dropdown-menu dept-floating-menu" style="display: none;">
                                <div class="dept-menu-search-wrap">
                                    <svg class="dept-menu-search-ico" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="add-dept-hod-search-input" class="input-control dept-menu-search-input" placeholder="Search employee..." oninput="filterAddDeptHodDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="add-dept-hod-dropdown-list" class="dept-menu-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group dept-field-group">
                        <label class="shift-field-label">Parent Department <span style="font-weight: 500; text-transform: none; opacity: 0.75;">(Optional)</span></label>
                        <div class="searchable-dropdown-wrapper" id="add-dept-parent-search-wrapper" style="position: relative;">
                            <button type="button" id="add-dept-parent-dropdown-btn" class="input-control dept-picker-btn" onclick="toggleDeptParentDropdown('add')">
                                <span id="add-dept-parent-selected-name" class="dept-picker-text">None (Top-Level Department)</span>
                                <svg class="dept-picker-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <input type="hidden" id="add-dept-parent" value="">
                            <div id="add-dept-parent-dropdown-menu" class="searchable-dropdown-menu dept-floating-menu" style="display: none;">
                                <div class="dept-menu-search-wrap">
                                    <svg class="dept-menu-search-ico" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="add-dept-parent-search-input" class="input-control dept-menu-search-input" placeholder="Search department..." oninput="filterDeptParentDropdown('add', this.value)" autocomplete="off">
                                </div>
                                <div id="add-dept-parent-dropdown-list" class="dept-menu-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="shift-field-label" for="add-dept-description">Description</label>
                        <textarea id="add-dept-description" class="input-control" rows="2" placeholder="Brief outline of operations or duties..."></textarea>
                    </div>
                </div>
                <div class="modal-footer dept-modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('add-department-modal')">Cancel</button>
                    <button type="submit" class="emp-primary-btn">Create Department</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: EDIT DEPARTMENT -->
    <div id="edit-department-modal" class="modal-overlay">
        <div class="modal-card dept-modal-card" style="max-width: 470px;">
            <div class="modal-header dept-modal-header">
                <h3>Edit Department</h3>
                <button type="button" class="btn-modal-close" onclick="closeModal('edit-department-modal')" aria-label="Close">✕</button>
            </div>
            <form id="edit-department-form" onsubmit="handleEditDepartmentSubmit(event)">
                <input type="hidden" id="edit-dept-id">
                <div class="modal-body dept-modal-body">
                    <div class="form-group dept-field-group">
                        <label class="shift-field-label" for="edit-dept-name">Department Name *</label>
                        <input type="text" id="edit-dept-name" class="input-control" required>
                    </div>

                    <div class="form-group dept-field-group">
                        <label class="shift-field-label">Head of Department (HOD)</label>
                        <div class="searchable-dropdown-wrapper" id="edit-dept-hod-search-wrapper" style="position: relative;">
                            <button type="button" id="edit-dept-hod-dropdown-btn" class="input-control dept-picker-btn" onclick="toggleEditDeptHodDropdown()">
                                <span class="dept-picker-left">
                                    <span id="edit-dept-hod-avatar" class="dept-hod-mini-avatar" style="display: none;"></span>
                                    <span id="edit-dept-hod-selected-name" class="dept-picker-text is-placeholder">No HOD appointed</span>
                                </span>
                                <svg class="dept-picker-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <input type="hidden" id="edit-dept-hod" value="">
                            <div id="edit-dept-hod-dropdown-menu" class="searchable-dropdown-menu dept-floating-menu" style="display: none;">
                                <div class="dept-menu-search-wrap">
                                    <svg class="dept-menu-search-ico" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="edit-dept-hod-search-input" class="input-control dept-menu-search-input" placeholder="Search employee..." oninput="filterEditDeptHodDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="edit-dept-hod-dropdown-list" class="dept-menu-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group dept-field-group">
                        <label class="shift-field-label">Parent Department <span style="font-weight: 500; text-transform: none; opacity: 0.75;">(Optional)</span></label>
                        <div class="searchable-dropdown-wrapper" id="edit-dept-parent-search-wrapper" style="position: relative;">
                            <button type="button" id="edit-dept-parent-dropdown-btn" class="input-control dept-picker-btn" onclick="toggleDeptParentDropdown('edit')">
                                <span id="edit-dept-parent-selected-name" class="dept-picker-text">None (Top-Level Department)</span>
                                <svg class="dept-picker-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <input type="hidden" id="edit-dept-parent" value="">
                            <div id="edit-dept-parent-dropdown-menu" class="searchable-dropdown-menu dept-floating-menu" style="display: none;">
                                <div class="dept-menu-search-wrap">
                                    <svg class="dept-menu-search-ico" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="edit-dept-parent-search-input" class="input-control dept-menu-search-input" placeholder="Search department..." oninput="filterDeptParentDropdown('edit', this.value)" autocomplete="off">
                                </div>
                                <div id="edit-dept-parent-dropdown-list" class="dept-menu-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="shift-field-label" for="edit-dept-description">Description</label>
                        <textarea id="edit-dept-description" class="input-control" rows="2" placeholder="Brief outline of operations or duties..."></textarea>
                    </div>
                </div>
                <div class="modal-footer dept-modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('edit-department-modal')">Cancel</button>
                    <button type="submit" class="emp-primary-btn">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: ADD TEAM (HOD & ADMIN) -->
    <div id="add-team-modal" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h3 style="display: flex; align-items: center; gap: 8px;">👥 Create New Team</h3>
                    <p style="font-size: 12px; color: var(--text-muted); margin: 2px 0 0 0;">Form a specialized operational unit under your department.</p>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('add-team-modal')">✕</button>
            </div>
            <form id="add-team-form" onsubmit="handleSaveTeamSubmit(event)">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Parent Department *</label>
                        <select id="add-team-dept" class="input-control" required>
                            <!-- Populated dynamically -->
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Team Name *</label>
                        <input type="text" id="add-team-name" class="input-control" placeholder="e.g. Facebook Team, YouTube Lead, NLE Unit" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Team Focus / Scope</label>
                        <textarea id="add-team-description" class="input-control" rows="2" placeholder="Tasks, platform responsibilities, or workflow goals..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('add-team-modal')">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="font-weight: 700;">✨ Create Team</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: EDIT TEAM -->
    <div id="edit-team-modal" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h3 style="display: flex; align-items: center; gap: 8px;">✏️ Edit Team Details</h3>
                    <p style="font-size: 12px; color: var(--text-muted); margin: 2px 0 0 0;">Update team title, parent department, or description.</p>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('edit-team-modal')">✕</button>
            </div>
            <form id="edit-team-form" onsubmit="handleEditTeamSubmit(event)">
                <input type="hidden" id="edit-team-id">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Parent Department *</label>
                        <select id="edit-team-dept" class="input-control" required>
                            <!-- Populated dynamically -->
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Team Name *</label>
                        <input type="text" id="edit-team-name" class="input-control" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Team Focus / Scope</label>
                        <textarea id="edit-team-description" class="input-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('edit-team-modal')">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="font-weight: 700;">💾 Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: DEPARTMENT DRILLDOWN (VIEW TEAMS & ROSTER) -->
    <div id="department-drilldown-modal" class="modal-overlay">
        <div class="modal-card modal-card-lg" style="max-width: 860px;">
            <div class="modal-header" style="background: linear-gradient(135deg, rgba(59, 130, 246, 0.08) 0%, rgba(139, 92, 246, 0.08) 100%); border-bottom: 1px solid var(--border-color);">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div id="drilldown-dept-icon" style="width: 44px; height: 44px; border-radius: 12px; background: var(--primary); color: #fff; font-size: 22px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 10px rgba(37,99,235,0.25);">🏢</div>
                    <div>
                        <h3 id="drilldown-dept-name" style="margin: 0; font-size: 18px; color: var(--text-main); display: flex; align-items: center; gap: 8px;">Department Name</h3>
                        <p id="drilldown-dept-meta" style="font-size: 12px; color: var(--text-muted); margin: 2px 0 0 0;">HOD • Staff Members • Teams</p>
                    </div>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('department-drilldown-modal')">✕</button>
            </div>

            <div class="modal-body" style="padding: 16px 20px; gap: 18px;">
                <!-- Header Stats Bar & Actions -->
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding: 12px 16px; background: var(--bg-card-elevated); border-radius: 10px; border: 1px solid var(--border-color);">
                    <div style="display: flex; gap: 18px; flex-wrap: wrap;" id="drilldown-dept-stats">
                        <!-- Populated dynamically -->
                    </div>
                    <div id="drilldown-actions-bar" style="display: flex; gap: 8px;">
                        <!-- "+ Add Team to Dept" button populated dynamically -->
                    </div>
                </div>

                <!-- Unassigned Staff Box in this Department -->
                <div id="drilldown-unassigned-container" style="display: none;">
                    <!-- Populated dynamically if there are unassigned staff in this department -->
                </div>

                <!-- Department Teams & Roster List -->
                <div>
                    <h4 style="font-size: 14px; margin: 0 0 10px 0; color: var(--text-main); display: flex; align-items: center; justify-content: space-between;">
                        <span>📋 Operational Teams & Staff Roster</span>
                        <span id="drilldown-team-count-badge" class="badge" style="font-size: 11px; background: var(--primary-light); color: var(--primary);">0 Teams</span>
                    </h4>
                    <div id="drilldown-teams-list" style="display: flex; flex-direction: column; gap: 14px;">
                        <!-- Populated dynamically with teams & their assigned staff -->
                    </div>
                </div>
            </div>

            <div class="modal-footer" style="padding: 12px 20px;">
                <button type="button" class="btn btn-outline" onclick="closeModal('department-drilldown-modal')">Close</button>
            </div>
        </div>
    </div>

    <!-- MODAL: DEPARTMENT TRACKING OPTIONS & CONTENT MATRIX SETTINGS -->
    <div id="tracking-options-modal" class="modal-overlay">
        <div class="modal-card modal-card-lg" style="max-width: 920px;">
            <div class="modal-header" style="background: linear-gradient(135deg, rgba(37, 99, 235, 0.08) 0%, rgba(16, 185, 129, 0.08) 100%); border-bottom: 1px solid var(--border-color);">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="width: 44px; height: 44px; border-radius: 12px; background: linear-gradient(135deg, #2563eb, #0ea5e9); color: #fff; font-size: 22px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 10px rgba(37,99,235,0.25);">⚙️</div>
                    <div>
                        <h3 style="margin: 0; font-size: 18px; color: var(--text-main); display: flex; align-items: center; gap: 8px;">
                            <span>Department Tracking & Matrix Options</span>
                            <span id="tracking-modal-dept-badge" class="badge" style="background: var(--primary-light); color: var(--primary); font-size: 11px;">Digital Media</span>
                        </h3>
                        <p style="font-size: 12px; color: var(--text-muted); margin: 2px 0 0 0;">
                            Configure Content Types & Tracking Desks for worksheets and the Content Matrix.
                        </p>
                    </div>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeModal('tracking-options-modal')">✕</button>
            </div>

            <div class="modal-body" style="padding: 18px 22px; gap: 16px; max-height: calc(85vh - 120px); overflow-y: auto;">
                <!-- Super Admin Department Selector (Hidden for HOD) -->
                <div id="tracking-admin-dept-picker-row" style="display: none; align-items: center; justify-content: space-between; padding: 10px 14px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span style="font-size: 14px;">🏢</span>
                        <strong style="font-size: 13px;">Manage Options for Department:</strong>
                    </div>
                    <select id="tracking-admin-dept-select" class="input-control" style="width: auto; min-width: 200px; padding: 5px 10px; font-size: 13px; font-weight: 600;" onchange="handleTrackingDeptSwitch(this.value)">
                        <!-- Populated dynamically -->
                    </select>
                </div>

                <!-- Modal Sub-Tabs Navigation -->
                <div style="display: flex; gap: 8px; border-bottom: 2px solid var(--border-color); padding-bottom: 8px; flex-wrap: wrap;">
                    <button type="button" id="tab-btn-worksheet-cols" class="btn btn-primary tracking-modal-tab-btn" style="padding: 6px 14px; font-size: 12.5px; font-weight: 700;" onclick="switchTrackingModalTab('cols')">
                        📋 Worksheet Columns & Layout
                    </button>
                    <button type="button" id="tab-btn-content-types" class="btn btn-outline tracking-modal-tab-btn" style="padding: 6px 14px; font-size: 12.5px; font-weight: 600;" onclick="switchTrackingModalTab('content_types')">
                        🎬 Content Types
                    </button>
                    <button type="button" id="tab-btn-tracking-depts" class="btn btn-outline tracking-modal-tab-btn" style="padding: 6px 14px; font-size: 12.5px; font-weight: 600;" onclick="switchTrackingModalTab('tracking_depts')">
                        🏢 Tracking Desks / Depts
                    </button>
                    <button type="button" id="tab-btn-hod-settings" class="btn btn-outline tracking-modal-tab-btn" style="padding: 6px 14px; font-size: 12.5px; font-weight: 600;" onclick="switchTrackingModalTab('hod_settings')">
                        ✍️ HOD Verification & Print Rules
                    </button>
                </div>

                <!-- ================= TAB 1: WORKSHEET COLUMNS BUILDER ================= -->
                <div id="tracking-tab-section-cols" class="tracking-tab-section" style="display: flex; flex-direction: column; gap: 14px;">
                    <!-- Informational Tip Banner -->
                    <div style="display: flex; align-items: flex-start; gap: 10px; padding: 10px 14px; background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.2); border-radius: var(--radius-md); font-size: 12px; line-height: 1.5; color: var(--text-main);">
                        <span style="font-size: 16px; line-height: 1;">💡</span>
                        <div>
                            <strong>Worksheet Columns & Post-Checkout Rules:</strong> Customize worksheet column headers, reorder columns (<strong>◀ Left</strong> / <strong>▶ Right</strong>), or toggle visibility. You can also specify which fields employees can edit <strong>after shift checkout</strong> (e.g. <strong>Link / Upload</strong> is editable by default so employees can paste URLs when stories are published, while duty time and task titles remain safely locked).
                        </div>
                    </div>

                    <!-- Add New Column Card -->
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 14px 16px; box-shadow: var(--shadow-sm);">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                            <h4 style="margin: 0; font-size: 13.5px; font-weight: 700; display: flex; align-items: center; gap: 6px;">
                                <span>➕ Add Custom Column to Worksheet</span>
                            </h4>
                        </div>

                        <form onsubmit="handleWorksheetColumnAddSubmit(event)" style="display: flex; flex-direction: column; gap: 10px;">
                            <div style="display: grid; grid-template-columns: 2fr 1.5fr auto; gap: 10px; align-items: end;">
                                <div>
                                    <label class="form-label" style="font-size: 11px; margin-bottom: 3px;">Column Name / Header *</label>
                                    <input type="text" id="new-col-label" class="input-control" placeholder="e.g. Story Slug, Guest Name, Status..." style="font-size: 12.5px; width: 100%;" required>
                                </div>
                                <div>
                                    <label class="form-label" style="font-size: 11px; margin-bottom: 3px;">Column Type *</label>
                                    <select id="new-col-type" class="input-control" style="font-size: 12.5px; width: 100%;" onchange="toggleNewColumnOptionsInput(this.value)">
                                        <option value="text">📝 Text Input</option>
                                        <option value="select">🔽 Dropdown Selection</option>
                                        <option value="link">🔗 Link / URL</option>
                                        <option value="number">🔢 Number</option>
                                    </select>
                                </div>
                                <div>
                                    <button type="submit" class="btn btn-primary" style="padding: 7px 16px; font-size: 12.5px; font-weight: 700; white-space: nowrap;">
                                        ➕ Add Column
                                    </button>
                                </div>
                            </div>

                            <div style="display: flex; align-items: center; gap: 8px;">
                                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; color: var(--text-muted); cursor: pointer;">
                                    <input type="checkbox" id="new-col-editable-after-lock">
                                    <span>Allow employees to edit this column after shift checkout (e.g. links or updates)</span>
                                </label>
                            </div>

                            <!-- Additional options input when 'select' type is chosen -->
                            <div id="new-col-options-row" style="display: none; background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
                                <label class="form-label" style="font-size: 11px; margin-bottom: 3px;">Dropdown Choices (Comma-separated)</label>
                                <input type="text" id="new-col-options-input" class="input-control" placeholder="e.g. Draft, In Review, Ready to Post, Published" style="font-size: 12px; width: 100%;">
                            </div>
                        </form>
                    </div>

                    <!-- Columns Reorder & Rename List -->
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 14px 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
                            <h4 style="margin: 0; font-size: 13.5px; font-weight: 700;">
                                Active Columns (Ordered Left to Right in Worksheet)
                            </h4>
                            <span id="worksheet-columns-count-badge" class="badge" style="font-size: 11px;">5 Columns</span>
                        </div>

                        <div id="worksheet-columns-list" style="display: flex; flex-direction: column; gap: 8px; max-height: 380px; overflow-y: auto;">
                            <div style="text-align: center; color: var(--text-muted); padding: 20px; font-size: 12px;">Loading columns...</div>
                        </div>
                    </div>
                </div>

                <!-- ================= TAB 2: CONTENT TYPES ONLY ================= -->
                <div id="tracking-tab-section-content-types" class="tracking-tab-section" style="display: none; flex-direction: column; gap: 14px;">
                    <!-- Informational Tip Banner -->
                    <div style="display: flex; align-items: flex-start; gap: 10px; padding: 10px 14px; background: rgba(147, 51, 234, 0.08); border: 1px solid rgba(147, 51, 234, 0.2); border-radius: var(--radius-md); font-size: 12px; line-height: 1.5; color: var(--text-main);">
                        <span style="font-size: 16px; line-height: 1;">🎬</span>
                        <div>
                            <strong>Department Content Types:</strong> These categories define the type of output produced by your team (e.g. <em>Reels, YT Videos, Post Cards, FB Videos, Podcast</em>). They populate the <strong>Content Type</strong> dropdown in worksheet rows and serve as the columns in your <strong>Department Content Matrix</strong> report.
                        </div>
                    </div>

                    <!-- Add New Content Type Card -->
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 14px 16px; box-shadow: var(--shadow-sm);">
                        <h4 style="margin: 0 0 10px 0; font-size: 13.5px; font-weight: 700;">➕ Add New Content Type</h4>
                        <form onsubmit="handleTrackingOptionAddSubmit(event, 'content_type')" style="display: flex; gap: 8px;">
                            <input type="text" id="new-content-type-name" class="input-control" placeholder="Add type name (e.g. Shorts, Live Stream, Highlights, Promo)..." style="flex: 1; font-size: 12.5px;" required>
                            <button type="submit" class="btn btn-primary" style="padding: 7px 16px; font-size: 12.5px; font-weight: 700; white-space: nowrap;">
                                ➕ Add Type
                            </button>
                        </form>
                    </div>

                    <!-- Content Types List Card -->
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 14px 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
                            <h4 style="margin: 0; font-size: 13.5px; font-weight: 700;">Active Content Types for This Department</h4>
                            <span id="content-types-count-badge" class="badge" style="font-size: 11px;">0 items</span>
                        </div>
                        <div id="tracking-content-types-list" style="display: flex; flex-direction: column; gap: 8px; max-height: 380px; overflow-y: auto; padding-right: 4px;">
                            <div style="text-align: center; color: var(--text-muted); padding: 20px; font-size: 12px;">Loading options...</div>
                        </div>
                    </div>
                </div>

                <!-- ================= TAB 3: TRACKING DEPARTMENTS / DESKS ONLY ================= -->
                <div id="tracking-tab-section-tracking-depts" class="tracking-tab-section" style="display: none; flex-direction: column; gap: 14px;">
                    <!-- Informational Tip Banner -->
                    <div style="display: flex; align-items: flex-start; gap: 10px; padding: 10px 14px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.2); border-radius: var(--radius-md); font-size: 12px; line-height: 1.5; color: var(--text-main);">
                        <span style="font-size: 16px; line-height: 1;">🏢</span>
                        <div>
                            <strong>Tracking Desks / Departments:</strong> These define the assignment desks, target channels, or internal units your team creates work for (e.g. <em>Digital, News Room, Programming, Documentary, Others</em>). They populate the <strong>Department</strong> dropdown in worksheet rows and serve as the rows in your <strong>Department Content Matrix</strong> report.
                        </div>
                    </div>

                    <!-- Add New Tracking Desk Card -->
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 14px 16px; box-shadow: var(--shadow-sm);">
                        <h4 style="margin: 0 0 10px 0; font-size: 13.5px; font-weight: 700;">➕ Add New Tracking Desk / Department</h4>
                        <form onsubmit="handleTrackingOptionAddSubmit(event, 'tracking_dept')" style="display: flex; gap: 8px;">
                            <input type="text" id="new-tracking-dept-name" class="input-control" placeholder="Add desk name (e.g. Discover Pakistan, Web Portal, Satellite Feed)..." style="flex: 1; font-size: 12.5px;" required>
                            <button type="submit" class="btn btn-primary" style="padding: 7px 16px; font-size: 12.5px; font-weight: 700; white-space: nowrap;">
                                ➕ Add Desk
                            </button>
                        </form>
                    </div>

                    <!-- Tracking Desks List Card -->
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 14px 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
                            <h4 style="margin: 0; font-size: 13.5px; font-weight: 700;">Active Tracking Desks for This Department</h4>
                            <span id="tracking-depts-count-badge" class="badge" style="font-size: 11px;">0 items</span>
                        </div>
                        <div id="tracking-depts-list" style="display: flex; flex-direction: column; gap: 8px; max-height: 380px; overflow-y: auto; padding-right: 4px;">
                            <div style="text-align: center; color: var(--text-muted); padding: 20px; font-size: 12px;">Loading options...</div>
                        </div>
                    </div>
                </div>

                <!-- ================= TAB 4: HOD VERIFICATION & PRINT RESTRICTION SETTINGS ================= -->
                <div id="tracking-tab-section-hod-settings" class="tracking-tab-section" style="display: none; flex-direction: column; gap: 16px;">
                    <!-- Informational Tip Banner -->
                    <div style="display: flex; align-items: flex-start; gap: 10px; padding: 12px 16px; background: rgba(14, 165, 233, 0.08); border: 1px solid rgba(14, 165, 233, 0.25); border-radius: var(--radius-md); font-size: 12.5px; line-height: 1.55; color: var(--text-main);">
                        <span style="font-size: 20px; line-height: 1;">🛡️</span>
                        <div>
                            <strong>Department-Specific HOD Verification Workflow:</strong> Customize how worksheets in this department are reviewed and printed. Each HOD has full autonomy to choose if they want to verify sheets on the system, restrict employees from printing until approved, and automatically embed an official <strong>Digital Verification & Approval Seal</strong> on the printed sheet!
                        </div>
                    </div>

                    <!-- Configuration Card -->
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 18px 20px; box-shadow: var(--shadow-sm); display: flex; flex-direction: column; gap: 18px;">
                        <h4 style="margin: 0; font-size: 14.5px; font-weight: 800; color: var(--text-main); display: flex; align-items: center; justify-content: space-between;">
                            <span>⚙️ Verification & Print Policy for <span id="hod-settings-dept-label" style="color: var(--primary);">This Department</span></span>
                            <span id="hod-settings-assigned-hod" class="badge" style="font-size: 11px; background: var(--bg-hover);">HOD: --</span>
                        </h4>

                        <!-- Policy 1: Enable HOD Sheet Verification -->
                        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; padding: 14px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                            <div style="flex: 1;">
                                <label for="setting-require-hod-check" style="font-size: 13.5px; font-weight: 700; color: var(--text-main); cursor: pointer; display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                    <span>✅ Enable HOD Digital Verification & Approval</span>
                                </label>
                                <p style="margin: 0; font-size: 12px; color: var(--text-muted); line-height: 1.45;">
                                    Allows HOD to inspect daily sheets on the system and click <strong>"Mark as Checked"</strong>. When marked checked, an official corporate verification stamp with HOD name & timestamp will automatically print on the sheet.
                                </p>
                            </div>
                            <label class="switch-toggle" style="margin-top: 4px; cursor: pointer;">
                                <input type="checkbox" id="setting-require-hod-check" onchange="handleHodCheckSettingChange(this)">
                                <span class="slider round"></span>
                            </label>
                        </div>

                        <!-- Policy 2: Block Printing until Checked -->
                        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; padding: 14px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                            <div style="flex: 1;">
                                <label for="setting-block-print-before-check" style="font-size: 13.5px; font-weight: 700; color: var(--text-main); cursor: pointer; display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                    <span>🔒 Restrict Employee Printing (Must be Checked by HOD First)</span>
                                </label>
                                <p style="margin: 0; font-size: 12px; color: var(--text-muted); line-height: 1.45;">
                                    Employees in this department <strong>cannot print</strong> their worksheet until their HOD inspects and marks it checked on the system. If turned off, employees can print anytime, and the sheet will show the digital stamp if already checked or physical signing line if not yet checked.
                                </p>
                            </div>
                            <label class="switch-toggle" style="margin-top: 4px; cursor: pointer;">
                                <input type="checkbox" id="setting-block-print-before-check">
                                <span class="slider round"></span>
                            </label>
                        </div>

                        <!-- Official Printout Seal Preview Card -->
                        <div style="border: 1px dashed var(--border-color); border-radius: var(--radius-md); padding: 14px 18px; background: linear-gradient(135deg, rgba(16, 185, 129, 0.04), rgba(59, 130, 246, 0.04));">
                            <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Printout Preview (HOD Signature Section)</span>
                            <div style="display: flex; align-items: center; justify-content: space-between; max-width: 380px; padding: 10px 14px; background: #fff; color: #0f172a; border: 1.5px solid #10b981; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06);">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div style="width: 32px; height: 32px; border-radius: 50%; background: #10b981; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 16px;">✓</div>
                                    <div>
                                        <div style="font-size: 11.5px; font-weight: 800; color: #065f46; letter-spacing: 0.3px;">DIGITALLY VERIFIED & APPROVED</div>
                                        <div style="font-size: 10px; color: #475569; font-weight: 600;">Verified by: <span id="preview-hod-name" style="font-weight: 700;">HOD Name</span></div>
                                        <div style="font-size: 9px; color: #64748b;">Automated Time-Stamped System Audit</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Save Button -->
                        <div style="display: flex; justify-content: flex-end; margin-top: 4px;">
                            <button type="button" class="btn btn-primary" style="padding: 8px 22px; font-weight: 700; font-size: 13px;" onclick="saveHodVerificationSettings()">
                                💾 Save Department Verification Rules
                            </button>
                        </div>
                    </div>
                </div>

            </div>

            <div class="modal-footer" style="padding: 12px 22px; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="btn btn-outline" style="color: var(--danger, #ef4444); border-color: rgba(239, 68, 68, 0.3); font-size: 12px;" onclick="handleResetActiveTrackingTabDefaults()">
                        🔄 Reset to Defaults
                    </button>
                </div>
                <button type="button" class="btn btn-primary" style="padding: 6px 18px; font-size: 13px;" onclick="closeModal('tracking-options-modal')">
                    Done
                </button>
            </div>
        </div>
    </div>

    <!-- GLOBAL PROFESSIONAL CONFIRMATION DIALOG -->
    <div id="app-confirm-dialog-modal" class="modal-overlay" style="z-index: 10100;">
        <div class="modal-card app-dialog-card" style="max-width: 440px; border-radius: 18px; text-align: center; padding: 0;">
            <div style="padding: 26px 24px 20px; display: flex; flex-direction: column; align-items: center;">
                <div id="app-confirm-icon-wrap" style="width: 58px; height: 58px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 26px; margin-bottom: 16px; background: rgba(239, 68, 68, 0.12); color: #ef4444; border: 1.5px solid rgba(239, 68, 68, 0.25); transition: all 0.2s ease;">
                    <span id="app-confirm-icon">⚠️</span>
                </div>
                <h3 id="app-confirm-title" style="margin: 0 0 8px 0; font-size: 18px; font-weight: 800; color: var(--text-main); letter-spacing: -0.2px;">Confirm Action</h3>
                <div id="app-confirm-message" style="font-size: 13.5px; color: var(--text-muted); line-height: 1.55; word-break: break-word; white-space: pre-line; max-height: 240px; overflow-y: auto;">
                    Are you sure you want to proceed?
                </div>
                <div id="app-confirm-subnote" style="display: none; margin-top: 12px; padding: 10px 14px; background: var(--bg-card-elevated); border-radius: 8px; font-size: 11.5px; color: var(--text-muted); border: 1px dashed var(--border-color); text-align: left; width: 100%;">
                </div>
            </div>
            <div style="background: var(--bg-card-elevated, #f8fafc); padding: 14px 20px; border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: flex-end; gap: 10px;">
                <button type="button" id="app-confirm-cancel-btn" class="btn btn-outline" style="min-width: 90px; padding: 8px 18px; font-size: 13px; font-weight: 600; border-radius: 8px;">
                    Cancel
                </button>
                <button type="button" id="app-confirm-proceed-btn" class="btn btn-danger" style="min-width: 110px; padding: 8px 20px; font-size: 13px; font-weight: 700; border-radius: 8px;">
                    Confirm
                </button>
            </div>
        </div>
    </div>

    <!-- GLOBAL PROFESSIONAL PROMPT DIALOG -->
    <div id="app-prompt-dialog-modal" class="modal-overlay" style="z-index: 10100;">
        <div class="modal-card app-dialog-card" style="max-width: 480px; border-radius: 18px; padding: 0;">
            <div style="padding: 22px 24px 16px;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                    <div id="app-prompt-icon-wrap" style="width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 22px; background: rgba(59, 130, 246, 0.12); color: var(--accent-blue, #2563eb); border: 1px solid rgba(59, 130, 246, 0.25);">
                        <span id="app-prompt-icon">📝</span>
                    </div>
                    <div style="flex: 1;">
                        <h3 id="app-prompt-title" style="margin: 0; font-size: 16.5px; font-weight: 800; color: var(--text-main);">Input Required</h3>
                        <p id="app-prompt-message" style="margin: 3px 0 0 0; font-size: 12.5px; color: var(--text-muted); line-height: 1.4;">Please provide details below:</p>
                    </div>
                    <button type="button" class="btn-modal-close" id="app-prompt-close-btn" style="align-self: flex-start;">✕</button>
                </div>
                <div style="margin-top: 14px;">
                    <textarea id="app-prompt-input" class="input-control" rows="3" style="width: 100%; font-size: 13px; resize: vertical; border-radius: 8px;" placeholder=""></textarea>
                </div>
            </div>
            <div style="background: var(--bg-card-elevated, #f8fafc); padding: 12px 20px; border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: flex-end; gap: 10px;">
                <button type="button" id="app-prompt-cancel-btn" class="btn btn-outline" style="min-width: 85px; padding: 8px 16px; font-size: 13px; font-weight: 600; border-radius: 8px;">
                    Cancel
                </button>
                <button type="button" id="app-prompt-submit-btn" class="btn btn-primary" style="min-width: 95px; padding: 8px 18px; font-size: 13px; font-weight: 700; border-radius: 8px;">
                    Submit
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL: LOG MISTAKE -->
    <div id="modal-log-mistake" class="modal-overlay" style="z-index: 10050;">
        <div class="modal-card" style="max-width: 480px; border-radius: 16px; padding: 0; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,0.25);">
            <div style="background: linear-gradient(135deg, rgba(245, 158, 11, 0.12), rgba(239, 68, 68, 0.08)); padding: 12px 18px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span style="font-size: 18px; line-height: 1;">⚠️</span>
                    <h3 style="margin: 0; font-size: 15px; font-weight: 800; color: var(--text-main);">Log Mistake</h3>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeAddMistakeModal()" style="font-size: 16px; padding: 4px 8px; line-height: 1;">✕</button>
            </div>

            <div style="padding: 16px 18px; max-height: 75vh; overflow-y: auto;">
                <input type="hidden" id="mistake-input-emp-id" value="">
                <input type="hidden" id="mistake-input-entry-id" value="">
                <input type="hidden" id="mistake-input-severity" value="minor">

                <!-- Employee & Date Banner -->
                <div style="background: var(--bg-card-elevated, #f8fafc); border: 1px solid var(--border-color); border-radius: 8px; padding: 8px 12px; margin-bottom: 12px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                    <div>
                        <div style="font-size: 10px; text-transform: uppercase; font-weight: 700; color: var(--text-muted); letter-spacing: 0.5px;">Employee</div>
                        <div id="mistake-display-emp-name" style="font-size: 13px; font-weight: 800; color: var(--text-main); margin-top: 1px;">Employee Name</div>
                    </div>
                    <div style="text-align: right;">
                        <div style="font-size: 10px; text-transform: uppercase; font-weight: 700; color: var(--text-muted); letter-spacing: 0.5px;">Date</div>
                        <input type="date" id="mistake-input-date" class="input-control" style="padding: 3px 6px; font-size: 12px; font-weight: 700; border-radius: 6px; border: 1px solid var(--border-color); background: var(--bg-input);">
                    </div>
                </div>

                <!-- Linked Task Preview (if applicable) -->
                <div id="mistake-task-preview-wrap" style="display: none; background: rgba(2, 132, 199, 0.08); border: 1px solid rgba(2, 132, 199, 0.2); border-radius: 8px; padding: 8px 12px; margin-bottom: 12px;">
                    <div style="font-size: 10px; font-weight: 700; color: #0284c7; text-transform: uppercase;">Linked Task Row</div>
                    <div id="mistake-task-preview-text" style="font-size: 12px; font-weight: 600; color: var(--text-main); margin-top: 1px;"></div>
                </div>

                <!-- Category -->
                <div style="margin-bottom: 12px;">
                    <label style="display: block; font-size: 11.5px; font-weight: 700; margin-bottom: 4px; color: var(--text-main);">Category</label>
                    <select id="mistake-input-category" class="input-control" style="width: 100%; font-size: 12.5px; padding: 7px 10px; border-radius: 8px;">
                        <option value="Spelling & Grammar">Spelling & Grammar</option>
                        <option value="Video / Visual Glitch">Video / Visual Glitch</option>
                        <option value="Audio Distortion / Levels">Audio Distortion / Levels</option>
                        <option value="Thumbnail & Graphics">Thumbnail & Graphics</option>
                        <option value="Incorrect Link / Slug">Incorrect Link / Slug</option>
                        <option value="Missed Deadline / Delay">Missed Deadline / Delay</option>
                        <option value="Policy / Guideline Violation">Policy / Guideline Violation</option>
                        <option value="General Mistake">General Mistake</option>
                    </select>
                </div>

                <!-- Mistake Summary Title -->
                <div style="margin-bottom: 12px;">
                    <label style="display: block; font-size: 11.5px; font-weight: 700; margin-bottom: 4px; color: var(--text-main);">Mistake Summary <span style="color:#ef4444;">*</span></label>
                    <input type="text" id="mistake-input-title" class="input-control" placeholder="e.g., Wrong spelling in 6:00 PM ticker headline" style="width: 100%; font-size: 13px; padding: 7px 10px; border-radius: 8px;">
                </div>

                <!-- Detailed Notes -->
                <div style="margin-bottom: 4px;">
                    <label style="display: block; font-size: 11.5px; font-weight: 700; margin-bottom: 4px; color: var(--text-main);">Detailed Notes / Guidance</label>
                    <textarea id="mistake-input-desc" class="input-control" rows="2" placeholder="Provide context or instructions to prevent recurrence..." style="width: 100%; font-size: 12.5px; padding: 7px 10px; border-radius: 8px; resize: vertical;"></textarea>
                </div>
            </div>

            <div style="background: var(--bg-card-elevated, #f8fafc); padding: 10px 18px; border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn btn-outline" onclick="closeAddMistakeModal()" style="min-width: 75px; padding: 6px 14px; font-size: 12px; font-weight: 600; border-radius: 6px;">
                    Cancel
                </button>
                <button type="button" id="btn-save-mistake" class="btn btn-warning" onclick="submitMistakeForm()" style="min-width: 110px; padding: 6px 16px; font-size: 12px; font-weight: 700; border-radius: 6px; background: #ea580c; border-color: #ea580c; color: #fff;">
                    <span>💾</span> Save Mistake
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL: VIEW EMPLOYEE MISTAKES RECORD -->
    <div id="modal-view-mistakes" class="modal-overlay" style="z-index: 10040;">
        <div class="modal-card" style="max-width: 750px; border-radius: 16px; padding: 0; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,0.3);">
            <div style="background: linear-gradient(135deg, rgba(245, 158, 11, 0.12), rgba(239, 68, 68, 0.08)); padding: 12px 18px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span style="font-size: 18px; line-height: 1;">⚠️</span>
                    <h3 style="margin: 0; font-size: 15px; font-weight: 800; color: var(--text-main);">
                        Mistakes Record — <span id="view-mistakes-emp-name" style="color: var(--primary, #0284c7);">Employee</span>
                    </h3>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <button type="button" class="btn btn-warning" onclick="openAddMistakeModal(null, currentMistakeEmpId)" style="padding: 4px 10px; font-size: 11.5px; font-weight: 700; border-radius: 6px; background: #ea580c; border-color: #ea580c; color: #fff;">
                        <span>+</span> Log New
                    </button>
                    <button type="button" class="btn-modal-close" onclick="closeMistakesModal()" style="font-size: 16px; padding: 4px 8px; line-height: 1;">✕</button>
                </div>
            </div>

            <!-- Summary KPI Statistics Bar (Compact) -->
            <div style="background: var(--bg-card-elevated, #f8fafc); padding: 8px 18px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <div style="background: var(--bg-card, #fff); border: 1px solid var(--border-color); border-radius: 6px; padding: 4px 12px; display: inline-flex; align-items: center; gap: 6px; font-size: 12px;">
                    <span style="font-weight: 700; color: var(--text-muted); text-transform: uppercase; font-size: 11px;">This Month (<span id="view-mistakes-month-label">Month</span>):</span>
                    <strong id="stat-mistakes-month" style="font-size: 14px; font-weight: 800; color: #d97706;">0</strong>
                </div>
                <div style="background: var(--bg-card, #fff); border: 1px solid var(--border-color); border-radius: 6px; padding: 4px 12px; display: inline-flex; align-items: center; gap: 6px; font-size: 12px;">
                    <span style="font-weight: 700; color: var(--text-muted); text-transform: uppercase; font-size: 11px;">This Year (<span id="view-mistakes-year-label">Year</span>):</span>
                    <strong id="stat-mistakes-year" style="font-size: 14px; font-weight: 800; color: var(--text-main);">0</strong>
                </div>
            </div>

            <div style="padding: 14px 18px; max-height: 55vh; overflow-y: auto;">
                <div id="view-mistakes-loading" style="display: none; text-align: center; padding: 25px; color: var(--text-muted); font-size: 12.5px;">
                    ⏳ Loading mistakes history...
                </div>

                <div id="view-mistakes-empty" style="display: none; text-align: center; padding: 30px 15px; color: var(--text-muted);">
                    <div style="font-size: 32px; margin-bottom: 6px;">🎉</div>
                    <div style="font-size: 14px; font-weight: 700; color: var(--text-main);">Zero Mistakes Recorded!</div>
                    <p style="font-size: 12px; margin: 3px 0 0 0;">No mistakes recorded for this evaluation period.</p>
                </div>

                <div class="table-responsive">
                    <table class="matrix-table" style="font-size: 12.5px;">
                        <thead>
                            <tr>
                                <th style="width: 15%;">Date</th>
                                <th style="width: 22%;">Category</th>
                                <th style="width: 47%;">Mistake & Guidance</th>
                                <th style="width: 12%;">Logged By</th>
                                <th style="width: 4%; text-align: center;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="view-mistakes-tbody">
                            <!-- Populated dynamically -->
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="background: var(--bg-card-elevated, #f8fafc); padding: 8px 18px; border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: flex-end;">
                <button type="button" class="btn btn-outline" onclick="closeMistakesModal()" style="min-width: 80px; padding: 5px 14px; font-size: 12px; font-weight: 600; border-radius: 6px;">
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL: SCHEDULE DISPATCH POST PUBLISHING -->
    <div id="schedule-dispatch-modal" class="modal-overlay" style="z-index: 10050;">
        <div class="modal-card" style="max-width: 520px; border-radius: 16px; overflow: hidden; box-shadow: 0 25px 60px rgba(0,0,0,0.35); border: 1px solid var(--border-color);">
            <div class="modal-header" style="background: linear-gradient(135deg, #0284c7, #0369a1); color: #fff; padding: 14px 20px; display: flex; align-items: center; justify-content: space-between;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span style="font-size: 20px;">🕒</span>
                    <h3 style="font-size: 16px; font-weight: 800; color: #fff; margin: 0; letter-spacing: 0.3px;">
                        Schedule Post Publishing
                    </h3>
                </div>
                <button type="button" class="btn-modal-close" onclick="closeScheduleDispatchModal()" style="color: #fff; background: rgba(255,255,255,0.15); border: none; border-radius: 6px; width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; font-size: 14px; font-weight: 700;">✕</button>
            </div>

            <form id="schedule-dispatch-form" onsubmit="handleConfirmScheduleDispatch(event)">
                <input type="hidden" id="schedule-dispatch-id" value="">
                <input type="hidden" id="schedule-dispatch-type" value="newsroom">
                <input type="hidden" id="schedule-dispatch-revert-val" value="">

                <div class="modal-body" style="padding: 18px 20px; display: flex; flex-direction: column; gap: 14px;">
                    <!-- Story Preview Context Box -->
                    <div style="background: var(--bg-card-elevated, rgba(2, 132, 199, 0.05)); border: 1px solid rgba(2, 132, 199, 0.2); border-radius: 10px; padding: 12px 14px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px;">
                            <span id="schedule-dispatch-channel-badge" style="display: inline-block;"></span>
                            <span id="schedule-dispatch-module-badge" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;"></span>
                        </div>
                        <div id="schedule-dispatch-title" style="font-size: 13.5px; font-weight: 800; color: var(--text-main); line-height: 1.35; margin-bottom: 4px;"></div>
                        <div id="schedule-dispatch-meta" style="font-size: 11px; color: var(--text-muted); display: flex; align-items: center; gap: 6px;"></div>
                    </div>

                    <!-- Date & Time Input -->
                    <div>
                        <label for="schedule-dispatch-datetime" style="display: block; font-size: 11.5px; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">
                            📅 Set Scheduled Date & Time (PKT)
                        </label>
                        <input type="datetime-local" id="schedule-dispatch-datetime" class="input-control" required style="width: 100%; font-size: 14px; font-weight: 700; padding: 10px 14px; border-radius: 8px; border: 2px solid #0284c7; background: var(--bg-input);">
                    </div>

                    <!-- Quick Preset Buttons -->
                    <div>
                        <div style="font-size: 11px; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; display: flex; align-items: center; gap: 4px;">
                            <span>⚡</span> Quick Schedule Presets
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px;">
                            <button type="button" class="btn btn-outline" onclick="setSchedulePreset('15m')" style="padding: 6px 4px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">+15 Mins</button>
                            <button type="button" class="btn btn-outline" onclick="setSchedulePreset('30m')" style="padding: 6px 4px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">+30 Mins</button>
                            <button type="button" class="btn btn-outline" onclick="setSchedulePreset('1h')" style="padding: 6px 4px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">+1 Hour</button>
                            <button type="button" class="btn btn-outline" onclick="setSchedulePreset('2h')" style="padding: 6px 4px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">+2 Hours</button>
                            <button type="button" class="btn btn-outline" onclick="setSchedulePreset('today_6pm')" style="padding: 6px 4px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">Today 6 PM</button>
                            <button type="button" class="btn btn-outline" onclick="setSchedulePreset('today_9pm')" style="padding: 6px 4px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">Today 9 PM</button>
                            <button type="button" class="btn btn-outline" onclick="setSchedulePreset('tomorrow_10am')" style="padding: 6px 4px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">Tmrw 10 AM</button>
                            <button type="button" class="btn btn-outline" onclick="setSchedulePreset('tomorrow_2pm')" style="padding: 6px 4px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">Tmrw 2 PM</button>
                        </div>
                    </div>

                    <!-- Information banner -->
                    <div style="background: rgba(2, 132, 199, 0.08); border-left: 3px solid #0284c7; padding: 8px 12px; border-radius: 0 6px 6px 0; font-size: 11.5px; color: var(--text-muted); line-height: 1.4;">
                        💡 <strong>Auto-Publish:</strong> When this scheduled time arrives, the status will automatically change from <em>Scheduled</em> to <strong>Published</strong> with this time recorded.
                    </div>
                </div>

                <div class="modal-footer" style="padding: 12px 20px; background: var(--bg-card-elevated, #f8fafc); border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline" onclick="closeScheduleDispatchModal()" style="padding: 8px 16px; font-size: 12.5px; font-weight: 600; border-radius: 6px;">
                        Cancel
                    </button>
                    <button type="submit" id="btn-submit-schedule-dispatch" class="btn btn-primary" style="background: linear-gradient(135deg, #0284c7, #0369a1); border: none; padding: 8px 18px; font-size: 12.5px; font-weight: 700; border-radius: 6px; color: #fff; display: inline-flex; align-items: center; gap: 6px;">
                        <span>🕒</span> Confirm & Schedule
                    </button>
                </div>
            </form>
        </div>
    </div>




