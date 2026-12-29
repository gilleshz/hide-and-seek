package fr.gshz.hideandseek.feature.map

import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Card
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.core.i18n.labelRes
import fr.gshz.hideandseek.core.ui.formatDistance
import fr.gshz.hideandseek.core.ui.theme.Spacing
import fr.gshz.hideandseek.domain.model.Compass
import fr.gshz.hideandseek.domain.model.RandomTarget
import fr.gshz.hideandseek.domain.model.Side

/** The hider's random photo spot, computed on this device from the hiders' own zone; never sent anywhere. */
internal fun randomTargetPin(uiState: MapUiState): ZonePin? {
    val target = uiState.outstandingQuestion?.randomTarget
    val zone = uiState.submittedZone
    if (uiState.side != Side.Hider || target == null || zone == null) return null
    return destinationPoint(zone.lat, zone.lng, target.distanceMeters.toDouble(), target.bearing.degrees)
}

@Composable
internal fun RandomTargetCard(uiState: MapUiState, modifier: Modifier = Modifier) {
    // A panel or sheet over the map takes this space back.
    val covered = uiState.simulation != null || uiState.poiBrowse != null || uiState.showZonePlacementPanel
    val pin = randomTargetPin(uiState).takeUnless { covered } ?: return
    val target: RandomTarget = uiState.outstandingQuestion?.randomTarget ?: return
    val self = uiState.markers.firstOrNull { it.isSelf }
    Card(modifier = modifier.padding(Spacing.sm)) {
        Column(modifier = Modifier.padding(Spacing.sm)) {
            Text(stringResource(R.string.random_target_title), style = MaterialTheme.typography.titleSmall)
            if (self != null) {
                val meters = haversineMeters(self.latitude, self.longitude, pin.latitude, pin.longitude)
                val bearing = bearingDegrees(self.latitude, self.longitude, pin.latitude, pin.longitude)
                Text(
                    if (meters <= TARGET_REACHED_METERS) {
                        stringResource(R.string.random_target_arrived)
                    } else {
                        stringResource(
                            R.string.random_target_distance,
                            formatDistance(meters, uiState.edition),
                            stringResource(Compass.nearest(bearing).labelRes()),
                        )
                    },
                )
            }
            Text(stringResource(R.string.random_target_facing, stringResource(target.facing.labelRes())))
            Text(
                stringResource(R.string.random_target_unreachable),
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
    }
}
