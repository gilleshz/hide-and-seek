package fr.gshz.hideandseek.feature.creategame

import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.Edition
import fr.gshz.hideandseek.domain.model.GameSize
import fr.gshz.hideandseek.domain.model.TransitCatalogSuggestion
import fr.gshz.hideandseek.domain.repository.AreaInfo

data class CreateGameActions(
    val onNameChange: (String) -> Unit,
    val onSizeChange: (GameSize) -> Unit,
    val onEditionChange: (Edition) -> Unit,
    val onCustomRuleChange: (CustomRule, Boolean) -> Unit,
    val onExpertModeChange: (Boolean) -> Unit,
    val onCreateClick: () -> Unit,
    val onAreaSearchQueryChange: (String) -> Unit = {},
    val onSearchAreasClick: () -> Unit = {},
    val onToggleArea: (AreaInfo) -> Unit = {},
    val onToggleTransitLineGroup: (TransitLineGroup) -> Unit = {},
    val onToggleTransitLineGroups: (List<TransitLineGroup>) -> Unit = {},
    val onToggleModeFilter: (String) -> Unit = {},
    val onTransitLineQueryChange: (String) -> Unit = {},
    val onToggleDiscoveryMode: (String) -> Unit = {},
    val onToggleAllDiscoveryModes: () -> Unit = {},
    val onShowDiscoveryModeDialog: () -> Unit = {},
    val onDismissDiscoveryModeDialog: () -> Unit = {},
    val onDiscoverOsmTransit: () -> Unit = {},
    val onLineBoundaryChange: (Boolean) -> Unit = {},
    val onRetryTransitPreview: () -> Unit = {},
    val onShowGtfsDialog: () -> Unit = {},
    val onDismissGtfsDialog: () -> Unit = {},
    val onGtfsUrlChange: (String) -> Unit = {},
    val onGtfsRealtimeUrlChange: (String) -> Unit = {},
    val onLiveDataProviderChange: (LiveDataProvider) -> Unit = {},
    val onLiveDataProfileChange: (String) -> Unit = {},
    val onGtfsDialogModeChange: (GtfsDialogMode) -> Unit = {},
    val onUploadGtfsFromUrl: () -> Unit = {},
    val onUploadGtfsFromFile: (ByteArray, String) -> Unit = { _, _ -> },
    val onRemoveGtfsSource: (String) -> Unit = {},
    val onToggleGtfsRoute: (String, String) -> Unit = { _, _ -> },
    val onToggleAllGtfsRoutes: (String) -> Unit = {},
    val onCatalogQueryChange: (String) -> Unit = {},
    val onSelectCatalogSuggestion: (TransitCatalogSuggestion) -> Unit = {},
    val onRetryCatalog: () -> Unit = {},
)
