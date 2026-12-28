package fr.gshz.hideandseek.feature.lobby

import android.Manifest
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.provider.Settings
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Chat
import androidx.compose.material.icons.filled.Groups
import androidx.compose.material.icons.filled.Route
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material.icons.filled.Info
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.core.location.LocationTrackingService
import fr.gshz.hideandseek.core.ui.CollapsibleSection
import fr.gshz.hideandseek.core.ui.hintRes
import fr.gshz.hideandseek.core.ui.titleRes
import fr.gshz.hideandseek.core.ui.ErrorText
import fr.gshz.hideandseek.core.ui.QrCode
import fr.gshz.hideandseek.core.ui.RoleBadge
import fr.gshz.hideandseek.core.ui.SectionHeader
import fr.gshz.hideandseek.core.ui.theme.AppTheme
import fr.gshz.hideandseek.core.ui.theme.Spacing
import fr.gshz.hideandseek.domain.model.Edition
import fr.gshz.hideandseek.domain.model.LeaderboardEntry
import fr.gshz.hideandseek.domain.model.Player
import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.Side

@Suppress("LongMethod", "CyclomaticComplexMethod")
@Composable
fun LobbyScreen(
    onOpenMapClick: (gameUuid: String) -> Unit,
    onOpenChatClick: (gameUuid: String) -> Unit = {},
    onNavigateHome: () -> Unit = {},
    onOpenSettingsClick: () -> Unit = {},
    viewModel: LobbyViewModel = hiltViewModel(),
) {
    val uiState by viewModel.uiState.collectAsStateWithLifecycle()
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current
    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) viewModel.onScreenResumed()
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    // The lobby is the back-stack root: consume back so it never closes the app; the map needs a side.
    BackHandler { if (uiState.mySide != null) onOpenMapClick(uiState.gameUuid) }
    val openAppSettings = {
        context.startActivity(
            Intent(
                Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                Uri.fromParts("package", context.packageName, null),
            ),
        )
    }
    var backgroundLocationMissing by rememberSaveable { mutableStateOf(false) }
    var playerTrackingStarted by rememberSaveable { mutableStateOf(false) }
    var spectatorTrackingStarted by rememberSaveable { mutableStateOf(false) }
    var showLocationDisclosure by rememberSaveable { mutableStateOf(false) }
    var preciseLocationMissing by rememberSaveable { mutableStateOf(false) }

    fun startTracking(spectator: Boolean) {
        ContextCompat.startForegroundService(
            context,
            LocationTrackingService.startIntent(context, spectator, uiState.gameName),
        )
        if (spectator) spectatorTrackingStarted = true else playerTrackingStarted = true
        preciseLocationMissing = false
    }

    val backgroundPermissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission(),
    ) { granted ->
        backgroundLocationMissing = !granted
        startTracking(spectator = false)
    }

    fun requestBackgroundOrStart() {
        val backgroundGranted = Build.VERSION.SDK_INT < Build.VERSION_CODES.Q ||
            ContextCompat.checkSelfPermission(
                context,
                Manifest.permission.ACCESS_BACKGROUND_LOCATION,
            ) == PackageManager.PERMISSION_GRANTED
        if (backgroundGranted) {
            startTracking(spectator = false)
        } else {
            backgroundPermissionLauncher.launch(Manifest.permission.ACCESS_BACKGROUND_LOCATION)
        }
    }

    val foregroundPermissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestMultiplePermissions(),
    ) { grants ->
        when (
            locationPermissionOutcome(
                fineGranted = grants[Manifest.permission.ACCESS_FINE_LOCATION] == true,
                coarseGranted = grants[Manifest.permission.ACCESS_COARSE_LOCATION] == true,
            )
        ) {
            LocationPermissionOutcome.Precise -> requestBackgroundOrStart()
            LocationPermissionOutcome.CoarseOnly -> preciseLocationMissing = true
            LocationPermissionOutcome.Denied -> Unit
        }
    }

    fun requestLocation() {
        val fine = ContextCompat.checkSelfPermission(
            context,
            Manifest.permission.ACCESS_FINE_LOCATION,
        ) == PackageManager.PERMISSION_GRANTED
        val coarse = ContextCompat.checkSelfPermission(
            context,
            Manifest.permission.ACCESS_COARSE_LOCATION,
        ) == PackageManager.PERMISSION_GRANTED
        when (locationPermissionOutcome(fine, coarse)) {
            LocationPermissionOutcome.Precise -> requestBackgroundOrStart()
            LocationPermissionOutcome.CoarseOnly -> preciseLocationMissing = true
            LocationPermissionOutcome.Denied -> foregroundPermissionLauncher.launch(foregroundLocationPermissions())
        }
    }

    LaunchedEffect(uiState.mySide, uiState.locationDisclosureAccepted) {
        val side = uiState.mySide ?: return@LaunchedEffect
        if (side == Side.Spectator) {
            playerTrackingStarted = false
            if (!spectatorTrackingStarted) startTracking(spectator = true)
            return@LaunchedEffect
        }
        if (playerTrackingStarted) return@LaunchedEffect
        if (uiState.locationDisclosureAccepted) {
            requestLocation()
        } else {
            showLocationDisclosure = true
        }
    }

    if (showLocationDisclosure) {
        AlertDialog(
            onDismissRequest = { showLocationDisclosure = false },
            title = { Text(stringResource(R.string.lobby_location_disclosure_title)) },
            text = { Text(stringResource(R.string.lobby_location_disclosure_body)) },
            confirmButton = {
                TextButton(
                    onClick = {
                        showLocationDisclosure = false
                        viewModel.onLocationDisclosureAccepted()
                    },
                ) {
                    Text(stringResource(R.string.lobby_location_disclosure_continue))
                }
            },
            dismissButton = {
                TextButton(onClick = { showLocationDisclosure = false }) {
                    Text(stringResource(R.string.lobby_location_disclosure_later))
                }
            },
        )
    }

    if (preciseLocationMissing) {
        AlertDialog(
            onDismissRequest = { preciseLocationMissing = false },
            title = { Text(stringResource(R.string.lobby_precise_location_title)) },
            text = { Text(stringResource(R.string.lobby_precise_location_body)) },
            confirmButton = {
                TextButton(
                    onClick = {
                        preciseLocationMissing = false
                        openAppSettings()
                    },
                ) {
                    Text(stringResource(R.string.lobby_precise_location_settings))
                }
            },
            dismissButton = {
                TextButton(onClick = { preciseLocationMissing = false }) {
                    Text(stringResource(R.string.lobby_location_disclosure_later))
                }
            },
        )
    }

    LaunchedEffect(uiState.navigatedHome) {
        if (uiState.navigatedHome) {
            stopLocationTracking(context)
            viewModel.onNavigatedHome()
            onNavigateHome()
        }
    }

    LobbyContent(
        uiState = uiState,
        actions = LobbyActions(
            onSideClick = viewModel::chooseSide,
            onStartRoundClick = viewModel::startRound,
            onOpenMapClick = { onOpenMapClick(uiState.gameUuid) },
            onOpenChatClick = { onOpenChatClick(uiState.gameUuid) },
            onHidingTimeChanged = viewModel::onHidingTimeChanged,
            onCreateNewRoundClick = viewModel::createNewRound,
            onStopRoundClick = viewModel::stopRound,
            onLeaveGameClick = viewModel::leaveGame,
            onDeleteGameClick = viewModel::deleteGame,
            onOpenSettingsClick = onOpenSettingsClick,
            onPlayerLongPress = viewModel::onPlayerLongPress,
            onDismissPlayerMenu = viewModel::dismissPlayerMenu,
            onRemovePlayerClick = viewModel::onRemovePlayerClick,
            onConfirmRemovePlayerClick = viewModel::confirmRemovePlayer,
            onDismissRemovePlayerConfirm = viewModel::dismissRemovePlayerConfirm,
        ),
        showBackgroundLocationHint = backgroundLocationMissing && uiState.mySide?.isPlayer() == true,
        showLocationOffHint = uiState.mySide?.isPlayer() == true && !playerTrackingStarted &&
            !preciseLocationMissing,
        onEnableLocation = {
            if (uiState.locationDisclosureAccepted) requestLocation() else showLocationDisclosure = true
        },
        onOpenLocationSettings = openAppSettings,
    )
}

internal data class LobbyActions(
    val onSideClick: (Side) -> Unit,
    val onStartRoundClick: () -> Unit,
    val onOpenMapClick: () -> Unit,
    val onOpenChatClick: () -> Unit = {},
    val onHidingTimeChanged: (String) -> Unit = {},
    val onCreateNewRoundClick: () -> Unit = {},
    val onStopRoundClick: () -> Unit = {},
    val onLeaveGameClick: () -> Unit = {},
    val onDeleteGameClick: () -> Unit = {},
    val onOpenSettingsClick: () -> Unit = {},
    val onPlayerLongPress: (Player) -> Unit = {},
    val onDismissPlayerMenu: () -> Unit = {},
    val onRemovePlayerClick: (Player) -> Unit = {},
    val onConfirmRemovePlayerClick: () -> Unit = {},
    val onDismissRemovePlayerConfirm: () -> Unit = {},
)

private fun stopLocationTracking(context: Context) {
    context.startService(
        Intent(context, LocationTrackingService::class.java)
            .setAction(LocationTrackingService.ACTION_STOP),
    )
}

private fun foregroundLocationPermissions(): Array<String> {
    val permissions = mutableListOf(Manifest.permission.ACCESS_FINE_LOCATION)
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
        permissions += Manifest.permission.POST_NOTIFICATIONS
    }
    return permissions.toTypedArray()
}

internal enum class LocationPermissionOutcome { Precise, CoarseOnly, Denied }

internal fun locationPermissionOutcome(
    fineGranted: Boolean,
    coarseGranted: Boolean,
): LocationPermissionOutcome = when {
    fineGranted -> LocationPermissionOutcome.Precise
    coarseGranted -> LocationPermissionOutcome.CoarseOnly
    else -> LocationPermissionOutcome.Denied
}

@Suppress("LongMethod", "LongParameterList", "CyclomaticComplexMethod")
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun LobbyContent(
    uiState: LobbyUiState,
    actions: LobbyActions,
    showBackgroundLocationHint: Boolean = false,
    showLocationOffHint: Boolean = false,
    onEnableLocation: () -> Unit = {},
    onOpenLocationSettings: () -> Unit = {},
    modifier: Modifier = Modifier,
) {
    Scaffold(
        modifier = modifier,
        topBar = {
            TopAppBar(
                title = {
                    Text(
                        text = uiState.gameName.ifBlank { stringResource(R.string.lobby_title) },
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                },
                actions = {
                    IconButton(onClick = actions.onOpenSettingsClick) {
                        Icon(
                            Icons.Filled.Settings,
                            contentDescription = stringResource(R.string.settings_title),
                        )
                    }
                    IconButton(onClick = actions.onOpenChatClick) {
                        BadgedBox(badge = { if (uiState.hasUnreadChat) Badge() }) {
                            Icon(
                                Icons.AutoMirrored.Filled.Chat,
                                contentDescription = stringResource(R.string.chat_title),
                            )
                        }
                    }
                },
            )
        },
    ) { innerPadding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(innerPadding)
                .verticalScroll(rememberScrollState())
                .padding(Spacing.lg),
            verticalArrangement = Arrangement.spacedBy(Spacing.md),
        ) {
            ErrorText(
                uiState.error,
                detail = uiState.errorDetail,
                errorKey = uiState.errorKey,
                errorArgs = uiState.errorArgs,
            )

            var showQr by remember { mutableStateOf(false) }
            GameCodeCard(
                code = uiState.gameJoinCode,
                isQrVisible = showQr,
                onToggleQrClick = { showQr = !showQr },
            )

            if (showQr && uiState.qrPayload != null) {
                QrCode(
                    content = uiState.qrPayload,
                    size = 180.dp,
                    modifier = Modifier.align(Alignment.CenterHorizontally),
                )
            }

            CustomRulesDisclosure(rules = uiState.customRules, edition = uiState.gameEdition)

            if (uiState.hasLeaderboard) {
                LeaderboardSection(entries = uiState.leaderboard)
            }

            var showStartConfirm by remember { mutableStateOf(false) }
            if (uiState.canStartRound) {
                HidingTimeField(value = uiState.hidingTimeMinutesInput, onValueChange = actions.onHidingTimeChanged)
                StartRoundButton(
                    isStarting = uiState.isStartingRound,
                    allSidesChosen = uiState.allPlayersChoseSide,
                    onClick = { showStartConfirm = true },
                )
            }
            if (showStartConfirm && uiState.canStartRound) {
                StartRoundDialog(
                    hidingTimeMinutes = uiState.hidingTimeMinutes,
                    roster = uiState.roster,
                    onConfirm = {
                        showStartConfirm = false
                        actions.onStartRoundClick()
                    },
                    onDismiss = { showStartConfirm = false },
                )
            }

            if (uiState.canCreateNewRound) {
                Button(
                    onClick = actions.onCreateNewRoundClick,
                    enabled = !uiState.isCreatingRound,
                    modifier = Modifier.fillMaxWidth(),
                ) {
                    if (uiState.isCreatingRound) {
                        CircularProgressIndicator(modifier = Modifier.size(20.dp), strokeWidth = 2.dp)
                    } else {
                        Text(stringResource(R.string.lobby_new_round))
                    }
                }
            }

            if (uiState.canStopRound) {
                FilledTonalButton(
                    onClick = actions.onStopRoundClick,
                    enabled = !uiState.isStoppingRound,
                    modifier = Modifier.fillMaxWidth(),
                ) {
                    Text(stringResource(R.string.lobby_stop_round))
                }
            }

            SectionHeader(text = stringResource(R.string.lobby_pick_side_title), icon = Icons.Filled.Route)
            SidePicker(
                selected = uiState.mySide,
                canChoose = uiState::canChoose,
                onSideClick = actions.onSideClick,
            )
            if (uiState.showRolesLocked) {
                RolesLockedHint()
            }

            if (uiState.mySide != null) {
                OpenMapButton(onOpenMapClick = actions.onOpenMapClick, showHint = showBackgroundLocationHint)
            }

            if (showLocationOffHint) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(Spacing.xs),
                ) {
                    Icon(
                        imageVector = Icons.Filled.Info,
                        contentDescription = null,
                        tint = MaterialTheme.colorScheme.onSurfaceVariant,
                        modifier = Modifier.size(16.dp),
                    )
                    Text(
                        text = stringResource(R.string.lobby_location_off),
                        modifier = Modifier.weight(1f),
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                    TextButton(onClick = onEnableLocation) {
                        Text(stringResource(R.string.lobby_location_enable))
                    }
                    TextButton(onClick = onOpenLocationSettings) {
                        Text(stringResource(R.string.lobby_precise_location_settings))
                    }
                }
            }

            SectionHeader(text = stringResource(R.string.lobby_roster_title), icon = Icons.Filled.Groups)
            if (uiState.isLoading) {
                CircularProgressIndicator()
            } else {
                RosterList(
                    roster = uiState.roster,
                    apiUrl = uiState.apiUrl,
                    onPlayerLongPress = actions.onPlayerLongPress,
                )
            }

            GameActionButtons(uiState = uiState, actions = actions)
        }
    }

    uiState.playerMenuTarget?.let { target ->
        PlayerActionsSheet(
            playerName = target.displayName,
            onRemovePlayer = { actions.onRemovePlayerClick(target) },
            onDismiss = actions.onDismissPlayerMenu,
        )
    }

    uiState.removeConfirmTarget?.let { target ->
        RemovePlayerDialog(
            state = RemovePlayerDialogState(
                targetName = target.displayName,
                isRemoving = uiState.isRemovingPlayer,
                error = uiState.removePlayerError,
                errorKey = uiState.removePlayerErrorKey,
                errorArgs = null,
            ),
            onConfirm = actions.onConfirmRemovePlayerClick,
            onDismiss = actions.onDismissRemovePlayerConfirm,
        )
    }
}

@Composable
private fun GameActionButtons(uiState: LobbyUiState, actions: LobbyActions) {
    var showDeleteConfirm by remember { mutableStateOf(false) }

    Spacer(Modifier.height(Spacing.sm))

    OutlinedButton(
        onClick = actions.onLeaveGameClick,
        enabled = !uiState.isLeaving && !uiState.isDeleting,
        modifier = Modifier.fillMaxWidth(),
    ) {
        if (uiState.isLeaving) {
            CircularProgressIndicator(modifier = Modifier.size(20.dp), strokeWidth = 2.dp)
        } else {
            Text(stringResource(R.string.lobby_leave_game))
        }
    }

    if (uiState.isHost) {
        OutlinedButton(
            onClick = { showDeleteConfirm = true },
            enabled = !uiState.isLeaving && !uiState.isDeleting,
            colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
            border = BorderStroke(1.dp, MaterialTheme.colorScheme.error),
            modifier = Modifier.fillMaxWidth(),
        ) {
            if (uiState.isDeleting) {
                CircularProgressIndicator(modifier = Modifier.size(20.dp), strokeWidth = 2.dp)
            } else {
                Text(stringResource(R.string.lobby_delete_game))
            }
        }
    }

    if (showDeleteConfirm) {
        DeleteGameDialog(
            onConfirm = {
                showDeleteConfirm = false
                actions.onDeleteGameClick()
            },
            onDismiss = { showDeleteConfirm = false },
        )
    }
}

@Composable
private fun DeleteGameDialog(onConfirm: () -> Unit, onDismiss: () -> Unit) {
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(stringResource(R.string.lobby_delete_game_confirm_title)) },
        text = { Text(stringResource(R.string.lobby_delete_game_confirm_body)) },
        confirmButton = {
            TextButton(
                onClick = onConfirm,
                colors = ButtonDefaults.textButtonColors(contentColor = MaterialTheme.colorScheme.error),
            ) {
                Text(stringResource(R.string.lobby_delete_game_confirm))
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) {
                Text(stringResource(R.string.lobby_ingest_features_dialog_cancel))
            }
        },
    )
}

@Composable
private fun CustomRulesDisclosure(
    rules: Set<CustomRule>,
    edition: Edition?,
    modifier: Modifier = Modifier,
) {
    if (rules.isEmpty()) return

    var expanded by rememberSaveable { mutableStateOf(false) }
    CollapsibleSection(
        text = stringResource(R.string.custom_rules_title),
        summary = pluralStringResource(R.plurals.custom_rules_active_count, rules.size, rules.size),
        expanded = expanded,
        onToggle = { expanded = !expanded },
        modifier = modifier.fillMaxWidth(),
    ) {
        rules.sorted().forEach { rule ->
            Text(text = stringResource(rule.titleRes()), style = MaterialTheme.typography.bodyMedium)
            Text(
                text = stringResource(rule.hintRes(edition)),
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
    }
}

@androidx.compose.ui.tooling.preview.Preview(showBackground = true)
@Composable
private fun LobbyContentPreview() {
    AppTheme {
        LobbyContent(
            uiState = LobbyUiState(
                gameName = "Berlin",
                gameUuid = "BER-4821",
                gameJoinCode = "CXUW37",
                roster = listOf(
                    Player("1", "Alice", Side.Seeker),
                    Player("2", "Bob", Side.Hider),
                    Player("3", "Carol"),
                ),
                mySide = Side.Seeker,
                isLoading = false,
                leaderboard = listOf(
                    LeaderboardEntry("r3", 3, listOf("Bob", "Carol"), 4200L, 8040L, 12, 25),
                    LeaderboardEntry("r1", 1, listOf("Alice"), 3600L, 6300L, 0, 10),
                    LeaderboardEntry("r2", 2, emptyList(), 2400L, 2400L, 0, 0),
                ),
            ),
            actions = LobbyActions(onSideClick = {}, onStartRoundClick = {}, onOpenMapClick = {}),
        )
    }
}
