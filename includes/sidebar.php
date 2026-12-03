<?php
/**
 * Barre latérale rétractable.
 * Variable attendue (optionnelle) : $activeMenu = 'dashboard' | 'agents' | 'affectations' | 'structures' | 'parametres' | 'profil'
 */
$activeMenu = $activeMenu ?? (isset($_GET['session']) ? 'audit' : 'agents');
?>
<div class="sidebar" id="sidebar" role="navigation" aria-label="Navigation principale">
    <div class="sidebar-header">
        <div class="logo-container">
            <img src="images/anpn.png" alt="ANPN" class="logo-flag">
        </div>
    </div>
    <div class="sidebar-menu">
        <?php if (canAccessSpace('dashboard')): ?>
        <button type="button" class="menu-item <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" data-tab="dashboard">
            <i class="bi bi-speedometer2"></i> <span class="menu-label">Tableau de Bord</span>
        </button>
        <?php endif; ?>
        <?php if (canAccessSpace('agents')): ?>
        <button type="button" class="menu-item <?= $activeMenu === 'agents' ? 'active' : '' ?>" data-tab="agents">
            <i class="bi bi-people-fill"></i> <span class="menu-label">agents</span>
        </button>
        <?php endif; ?>
        <?php if (canAccessSpace('affectations')): ?>
        <button type="button" class="menu-item <?= $activeMenu === 'affectations' ? 'active' : '' ?>" data-tab="affectations">
            <i class="bi bi-geo-alt"></i> <span class="menu-label">affectations</span>
        </button>
        <?php endif; ?>
        <?php if (canAccessSpace('structures')): ?>
        <button type="button" class="menu-item <?= $activeMenu === 'structures' ? 'active' : '' ?>" data-tab="structures">
            <i class="bi bi-diagram-3"></i> <span class="menu-label">Structure organisationnelle</span>
        </button>
        <?php endif; ?>
        <?php if (canAccessSpace('documents')): ?>
        <button type="button" class="menu-item <?= $activeMenu === 'ged' ? 'active' : '' ?>" data-tab="ged">
            <i class="bi bi-folder2-open"></i> <span class="menu-label">Gestion des documents</span>
        </button>
        <?php endif; ?>
        <?php if (canAccessSpace('parametres')): ?>
        <button type="button" class="menu-item <?= $activeMenu === 'parametres' ? 'active' : '' ?>" data-tab="parametres">
            <i class="bi bi-sliders"></i> <span class="menu-label">Paramètres</span>
        </button>
        <?php endif; ?>
        <?php if (isAdmin()): ?>
        <button type="button" class="menu-item <?= $activeMenu === 'audit' ? 'active' : '' ?>" data-tab="audit">
            <i class="bi bi-person-badge"></i> <span class="menu-label">Journal d'audit</span>
        </button>
        <?php endif; ?>
        <button type="button" class="menu-item <?= $activeMenu === 'profil' ? 'active' : '' ?>" data-tab="profil">
            <i class="bi bi-person-circle"></i> <span class="menu-label">Mon profil</span>
        </button>
    </div>
    <button class="theme-toggle" id="themeToggle" type="button" aria-pressed="false" title="Activer le mode sombre">
        <i class="bi bi-moon" aria-hidden="true"></i>
        <span class="theme-toggle-label">Mode sombre</span>
    </button>
</div>
<button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Fermer le menu"></button>
