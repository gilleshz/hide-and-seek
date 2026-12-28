package fr.gshz.hideandseek.feature.map

import kotlin.math.PI
import kotlin.math.abs
import kotlin.math.asin
import kotlin.math.atan2
import kotlin.math.cos
import kotlin.math.sin

private const val EARTH_RADIUS_METERS = 6_371_000.0
private const val FULL_TURN = 360.0

/** How close counts as being there: about the accuracy of GPS in a street. */
internal const val TARGET_REACHED_METERS = 30.0

/** Above this the screen faces up or down enough that the top edge, not the camera, says where one looks. */
private const val FLAT_PHONE_Z = 0.7f

/** The point [meters] away from a start point on the initial bearing [bearingDegrees]. */
internal fun destinationPoint(lat: Double, lng: Double, meters: Double, bearingDegrees: Double): ZonePin {
    val angular = meters / EARTH_RADIUS_METERS
    val bearing = Math.toRadians(bearingDegrees)
    val latRad = Math.toRadians(lat)
    val targetLat = asin(sin(latRad) * cos(angular) + cos(latRad) * sin(angular) * cos(bearing))
    val targetLng = Math.toRadians(lng) + atan2(
        sin(bearing) * sin(angular) * cos(latRad),
        cos(angular) - sin(latRad) * sin(targetLat),
    )
    return ZonePin(Math.toDegrees(targetLat), Math.toDegrees(targetLng))
}

/** Initial bearing from one point to another, clockwise from north in [0, 360). */
internal fun bearingDegrees(fromLat: Double, fromLng: Double, toLat: Double, toLng: Double): Double {
    val lat1 = Math.toRadians(fromLat)
    val lat2 = Math.toRadians(toLat)
    val dLng = Math.toRadians(toLng - fromLng)
    val y = sin(dLng) * cos(lat2)
    val x = cos(lat1) * sin(lat2) - sin(lat1) * cos(lat2) * cos(dLng)
    return normalizeDegrees(atan2(y, x) * FULL_TURN / (2 * PI))
}

internal fun normalizeDegrees(degrees: Double): Double = (degrees % FULL_TURN + FULL_TURN) % FULL_TURN

/**
 * Magnetic heading from an Android rotation matrix (row-major, device to East/North/Up): where the top
 * edge points when the phone lies flat, where the back camera points when it is held up for a photo.
 */
@Suppress("MagicNumber") // cells of the 3x3 matrix
internal fun headingDegrees(rotation: FloatArray): Double {
    val flat = abs(rotation[8]) > FLAT_PHONE_Z
    val east = if (flat) rotation[1] else -rotation[2]
    val north = if (flat) rotation[4] else -rotation[5]
    return normalizeDegrees(Math.toDegrees(atan2(east.toDouble(), north.toDouble())))
}
