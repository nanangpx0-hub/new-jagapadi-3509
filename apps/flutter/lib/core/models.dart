import 'dart:convert';
import 'dart:typed_data';

double? flexDouble(dynamic v) {
  if (v == null) return null;
  if (v is num) return v.toDouble();
  if (v is String) {
    return double.tryParse(v.trim().replaceAll(',', '.'));
  }
  return null;
}

int? flexInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  if (v is String) {
    return int.tryParse(v.trim());
  }
  return null;
}

const List<String> viewAllRoles = ['superadmin', 'admin', 'operator', 'statistisi'];

class User {
  final int id;
  final String name;
  final String email;
  final String? phone;
  final String? nip;
  final bool mustChangePassword;
  final String? themePreference;
  final int? assignedDistrictId;
  final District? assignedDistrict;
  final List<String> roles;
  final List<String> permissions;
  final String institution;

  User({
    required this.id,
    required this.name,
    required this.email,
    this.phone,
    this.nip,
    this.mustChangePassword = false,
    this.themePreference,
    this.assignedDistrictId,
    this.assignedDistrict,
    List<String>? roles,
    List<String>? permissions,
    this.institution = 'bps',
  })  : roles = roles ?? const [],
        permissions = permissions ?? const [];

  bool get canVerify => permissions.contains('reports.verify');

  bool get isOfficerAndViewer =>
      roles.contains('petugas') &&
      roles.contains('viewer') &&
      !roles.any((r) => viewAllRoles.contains(r));

  bool get canSeeCrossUserReports => canVerify || isOfficerAndViewer;

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id: flexInt(json['id']) ?? 0,
      name: json['name'] as String? ?? '',
      email: json['email'] as String? ?? '',
      phone: json['phone'] as String?,
      nip: json['nip'] as String?,
      mustChangePassword: json['must_change_password'] as bool? ?? false,
      themePreference: json['theme_preference'] as String?,
      assignedDistrictId: flexInt(json['assigned_district_id']),
      assignedDistrict: json['assigned_district'] is Map
          ? District.fromJson(Map<String, dynamic>.from(json['assigned_district']))
          : null,
      roles: (json['roles'] as List<dynamic>?)?.cast<String>() ?? const [],
      permissions: (json['permissions'] as List<dynamic>?)?.cast<String>() ?? const [],
      institution: json['institution'] as String? ?? 'bps',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'email': email,
      'phone': phone,
      'nip': nip,
      'must_change_password': mustChangePassword,
      'theme_preference': themePreference,
      'assigned_district_id': assignedDistrictId,
      'assigned_district': assignedDistrict?.toJson(),
      'roles': roles,
      'permissions': permissions,
      'institution': institution,
    };
  }

  User copyWith({
    int? id,
    String? name,
    String? email,
    String? phone,
    String? nip,
    bool? mustChangePassword,
    String? themePreference,
    int? assignedDistrictId,
    District? assignedDistrict,
    List<String>? roles,
    List<String>? permissions,
    String? institution,
  }) {
    return User(
      id: id ?? this.id,
      name: name ?? this.name,
      email: email ?? this.email,
      phone: phone ?? this.phone,
      nip: nip ?? this.nip,
      mustChangePassword: mustChangePassword ?? this.mustChangePassword,
      themePreference: themePreference ?? this.themePreference,
      assignedDistrictId: assignedDistrictId ?? this.assignedDistrictId,
      assignedDistrict: assignedDistrict ?? this.assignedDistrict,
      roles: roles ?? this.roles,
      permissions: permissions ?? this.permissions,
      institution: institution ?? this.institution,
    );
  }
}

class District {
  final int id;
  final String code;
  final String name;
  final double? latitude;
  final double? longitude;

  District({
    required this.id,
    required this.code,
    required this.name,
    this.latitude,
    this.longitude,
  });

  factory District.fromJson(Map<String, dynamic> json) {
    return District(
      id: flexInt(json['id']) ?? 0,
      code: json['code'] as String? ?? '',
      name: json['name'] as String? ?? '',
      latitude: flexDouble(json['latitude']),
      longitude: flexDouble(json['longitude']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'code': code,
      'name': name,
      'latitude': latitude,
      'longitude': longitude,
    };
  }

  District copyWith({
    int? id,
    String? code,
    String? name,
    double? latitude,
    double? longitude,
  }) {
    return District(
      id: id ?? this.id,
      code: code ?? this.code,
      name: name ?? this.name,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
    );
  }
}

class Village {
  final int id;
  final int districtId;
  final String code;
  final String name;

  Village({
    required this.id,
    required this.districtId,
    required this.code,
    required this.name,
  });

  factory Village.fromJson(Map<String, dynamic> json) {
    return Village(
      id: flexInt(json['id']) ?? 0,
      districtId: flexInt(json['district_id']) ?? 0,
      code: json['code'] as String? ?? '',
      name: json['name'] as String? ?? '',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'district_id': districtId,
      'code': code,
      'name': name,
    };
  }

  Village copyWith({
    int? id,
    int? districtId,
    String? code,
    String? name,
  }) {
    return Village(
      id: id ?? this.id,
      districtId: districtId ?? this.districtId,
      code: code ?? this.code,
      name: name ?? this.name,
    );
  }
}

class Sls {
  final int id;
  final int villageId;
  final String idsls;
  final String? idsubsls;
  final String? kdsubsls;
  final String code;
  final String name;

  Sls({
    required this.id,
    required this.villageId,
    this.idsls = '',
    this.idsubsls,
    this.kdsubsls,
    required this.code,
    required this.name,
  });

  String get displayCode {
    if (kdsubsls != null && kdsubsls!.isNotEmpty && kdsubsls != '00') {
      return '$code-$kdsubsls';
    }
    return code;
  }

  factory Sls.fromJson(Map<String, dynamic> json) {
    return Sls(
      id: flexInt(json['id']) ?? 0,
      villageId: flexInt(json['village_id']) ?? 0,
      idsls: json['idsls'] as String? ?? '',
      idsubsls: json['idsubsls'] as String?,
      kdsubsls: json['kdsubsls'] as String?,
      code: json['code'] as String? ?? '',
      name: json['name'] as String? ?? '',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'village_id': villageId,
      'idsls': idsls,
      'idsubsls': idsubsls,
      'kdsubsls': kdsubsls,
      'code': code,
      'name': name,
    };
  }

  Sls copyWith({
    int? id,
    int? villageId,
    String? idsls,
    String? idsubsls,
    String? kdsubsls,
    String? code,
    String? name,
  }) {
    return Sls(
      id: id ?? this.id,
      villageId: villageId ?? this.villageId,
      idsls: idsls ?? this.idsls,
      idsubsls: idsubsls ?? this.idsubsls,
      kdsubsls: kdsubsls ?? this.kdsubsls,
      code: code ?? this.code,
      name: name ?? this.name,
    );
  }
}

class LocateResult {
  final District? district;
  final Village? village;
  final Sls? sls;

  LocateResult({this.district, this.village, this.sls});

  factory LocateResult.fromJson(Map<String, dynamic> json) {
    return LocateResult(
      district: json['district'] is Map
          ? District.fromJson(Map<String, dynamic>.from(json['district']))
          : null,
      village: json['village'] is Map
          ? Village.fromJson(Map<String, dynamic>.from(json['village']))
          : null,
      sls: json['sls'] is Map
          ? Sls.fromJson(Map<String, dynamic>.from(json['sls']))
          : null,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'district': district?.toJson(),
      'village': village?.toJson(),
      'sls': sls?.toJson(),
    };
  }
}

class Commodity {
  final String code;
  final String name;

  Commodity({required this.code, required this.name});

  factory Commodity.fromJson(Map<String, dynamic> json) {
    return Commodity(
      code: json['code'] as String? ?? '',
      name: json['name'] as String? ?? '',
    );
  }

  Map<String, dynamic> toJson() {
    return {'code': code, 'name': name};
  }

  Commodity copyWith({String? code, String? name}) {
    return Commodity(code: code ?? this.code, name: name ?? this.name);
  }
}

class CropPhase {
  final String code;
  final String label;

  const CropPhase({required this.code, required this.label});

  factory CropPhase.fromJson(Map<String, dynamic> json) {
    return CropPhase(
      code: json['code'] as String? ?? '',
      label: json['label'] as String? ?? '',
    );
  }

  Map<String, dynamic> toJson() {
    return {'code': code, 'label': label};
  }

  CropPhase copyWith({String? code, String? label}) {
    return CropPhase(code: code ?? this.code, label: label ?? this.label);
  }
}

class Opt {
  final int id;
  final String code;
  final String name;
  final String? scientificName;
  final String? localName;
  final String category;
  final String? dangerLevel;
  final String targetCrop;
  final double? etlReference;
  final String? etlUnit;
  final String? description;
  final String? attackSigns;
  final String? management;
  final String? photoUrl;
  final String? photoCredit;
  final String? photoLicense;

  Opt({
    required this.id,
    required this.code,
    required this.name,
    this.scientificName,
    this.localName,
    this.category = '',
    this.dangerLevel,
    this.targetCrop = '',
    this.etlReference,
    this.etlUnit,
    this.description,
    this.attackSigns,
    this.management,
    this.photoUrl,
    this.photoCredit,
    this.photoLicense,
  });

  factory Opt.fromJson(Map<String, dynamic> json) {
    return Opt(
      id: flexInt(json['id']) ?? 0,
      code: json['code'] as String? ?? '',
      name: json['name'] as String? ?? '',
      scientificName: json['scientific_name'] as String?,
      localName: json['local_name'] as String?,
      category: json['category'] as String? ?? '',
      dangerLevel: json['danger_level'] as String?,
      targetCrop: json['target_crop'] as String? ?? '',
      etlReference: flexDouble(json['etl_reference']),
      etlUnit: json['etl_unit'] as String?,
      description: json['description'] as String?,
      attackSigns: json['attack_signs'] as String?,
      management: json['management'] as String?,
      photoUrl: json['photo_url'] as String?,
      photoCredit: json['photo_credit'] as String?,
      photoLicense: json['photo_license'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'code': code,
      'name': name,
      'scientific_name': scientificName,
      'local_name': localName,
      'category': category,
      'danger_level': dangerLevel,
      'target_crop': targetCrop,
      'etl_reference': etlReference,
      'etl_unit': etlUnit,
      'description': description,
      'attack_signs': attackSigns,
      'management': management,
      'photo_url': photoUrl,
      'photo_credit': photoCredit,
      'photo_license': photoLicense,
    };
  }

  Opt copyWith({
    int? id,
    String? code,
    String? name,
    String? scientificName,
    String? localName,
    String? category,
    String? dangerLevel,
    String? targetCrop,
    double? etlReference,
    String? etlUnit,
    String? description,
    String? attackSigns,
    String? management,
    String? photoUrl,
    String? photoCredit,
    String? photoLicense,
  }) {
    return Opt(
      id: id ?? this.id,
      code: code ?? this.code,
      name: name ?? this.name,
      scientificName: scientificName ?? this.scientificName,
      localName: localName ?? this.localName,
      category: category ?? this.category,
      dangerLevel: dangerLevel ?? this.dangerLevel,
      targetCrop: targetCrop ?? this.targetCrop,
      etlReference: etlReference ?? this.etlReference,
      etlUnit: etlUnit ?? this.etlUnit,
      description: description ?? this.description,
      attackSigns: attackSigns ?? this.attackSigns,
      management: management ?? this.management,
      photoUrl: photoUrl ?? this.photoUrl,
      photoCredit: photoCredit ?? this.photoCredit,
      photoLicense: photoLicense ?? this.photoLicense,
    );
  }
}

class Person {
  final int id;
  final String name;

  Person({required this.id, required this.name});

  factory Person.fromJson(Map<String, dynamic> json) {
    return Person(
      id: flexInt(json['id']) ?? 0,
      name: json['name'] as String? ?? '',
    );
  }

  Map<String, dynamic> toJson() {
    return {'id': id, 'name': name};
  }

  Person copyWith({int? id, String? name}) {
    return Person(id: id ?? this.id, name: name ?? this.name);
  }
}

class OptProposal {
  final int id;
  final String name;
  final String category;
  final String targetCrop;
  final String status;
  final String? reviewNotes;
  final String? photoUrl;
  final String? createdAt;

  OptProposal({
    required this.id,
    required this.name,
    this.category = '',
    this.targetCrop = '',
    required this.status,
    this.reviewNotes,
    this.photoUrl,
    this.createdAt,
  });

  factory OptProposal.fromJson(Map<String, dynamic> json) {
    return OptProposal(
      id: flexInt(json['id']) ?? 0,
      name: json['name'] as String? ?? '',
      category: json['category'] as String? ?? '',
      targetCrop: json['target_crop'] as String? ?? '',
      status: json['status'] as String? ?? '',
      reviewNotes: json['review_notes'] as String?,
      photoUrl: json['photo_url'] as String?,
      createdAt: json['created_at'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'category': category,
      'target_crop': targetCrop,
      'status': status,
      'review_notes': reviewNotes,
      'photo_url': photoUrl,
      'created_at': createdAt,
    };
  }

  OptProposal copyWith({
    int? id,
    String? name,
    String? category,
    String? targetCrop,
    String? status,
    String? reviewNotes,
    String? photoUrl,
    String? createdAt,
  }) {
    return OptProposal(
      id: id ?? this.id,
      name: name ?? this.name,
      category: category ?? this.category,
      targetCrop: targetCrop ?? this.targetCrop,
      status: status ?? this.status,
      reviewNotes: reviewNotes ?? this.reviewNotes,
      photoUrl: photoUrl ?? this.photoUrl,
      createdAt: createdAt ?? this.createdAt,
    );
  }
}

class ReportPhoto {
  final int id;
  final String filePath;
  final String? caption;

  ReportPhoto({required this.id, required this.filePath, this.caption});

  factory ReportPhoto.fromJson(Map<String, dynamic> json) {
    return ReportPhoto(
      id: flexInt(json['id']) ?? 0,
      filePath: json['file_path'] as String? ?? '',
      caption: json['caption'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {'id': id, 'file_path': filePath, 'caption': caption};
  }

  ReportPhoto copyWith({int? id, String? filePath, String? caption}) {
    return ReportPhoto(
      id: id ?? this.id,
      filePath: filePath ?? this.filePath,
      caption: caption ?? this.caption,
    );
  }
}

class PestDetail {
  final int? optId;
  final String? cropType;
  final int? cropAgeDays;
  final String? cropPhase;
  final String? intensityLevel;
  final double? affectedAreaHa;
  final double? threatenedAreaHa;
  final double? populationIntensity;
  final String? etlUnit;
  final bool? isAboveEtl;
  final String? controlRecommendation;
  final Opt? opt;

  PestDetail({
    this.optId,
    this.cropType,
    this.cropAgeDays,
    this.cropPhase,
    this.intensityLevel,
    this.affectedAreaHa,
    this.threatenedAreaHa,
    this.populationIntensity,
    this.etlUnit,
    this.isAboveEtl,
    this.controlRecommendation,
    this.opt,
  });

  factory PestDetail.fromJson(Map<String, dynamic> json) {
    return PestDetail(
      optId: flexInt(json['opt_id']),
      cropType: json['crop_type'] as String?,
      cropAgeDays: flexInt(json['crop_age_days']),
      cropPhase: json['crop_phase'] as String?,
      intensityLevel: json['intensity_level'] as String?,
      affectedAreaHa: flexDouble(json['affected_area_ha']),
      threatenedAreaHa: flexDouble(json['threatened_area_ha']),
      populationIntensity: flexDouble(json['population_intensity']),
      etlUnit: json['etl_unit'] as String?,
      isAboveEtl: json['is_above_etl'] as bool?,
      controlRecommendation: json['control_recommendation'] as String?,
      opt: json['opt'] is Map ? Opt.fromJson(Map<String, dynamic>.from(json['opt'])) : null,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'opt_id': optId,
      'crop_type': cropType,
      'crop_age_days': cropAgeDays,
      'crop_phase': cropPhase,
      'intensity_level': intensityLevel,
      'affected_area_ha': affectedAreaHa,
      'threatened_area_ha': threatenedAreaHa,
      'population_intensity': populationIntensity,
      'etl_unit': etlUnit,
      'is_above_etl': isAboveEtl,
      'control_recommendation': controlRecommendation,
      'opt': opt?.toJson(),
    };
  }

  PestDetail copyWith({
    int? optId,
    String? cropType,
    int? cropAgeDays,
    String? cropPhase,
    String? intensityLevel,
    double? affectedAreaHa,
    double? threatenedAreaHa,
    double? populationIntensity,
    String? etlUnit,
    bool? isAboveEtl,
    String? controlRecommendation,
    Opt? opt,
  }) {
    return PestDetail(
      optId: optId ?? this.optId,
      cropType: cropType ?? this.cropType,
      cropAgeDays: cropAgeDays ?? this.cropAgeDays,
      cropPhase: cropPhase ?? this.cropPhase,
      intensityLevel: intensityLevel ?? this.intensityLevel,
      affectedAreaHa: affectedAreaHa ?? this.affectedAreaHa,
      threatenedAreaHa: threatenedAreaHa ?? this.threatenedAreaHa,
      populationIntensity: populationIntensity ?? this.populationIntensity,
      etlUnit: etlUnit ?? this.etlUnit,
      isAboveEtl: isAboveEtl ?? this.isAboveEtl,
      controlRecommendation: controlRecommendation ?? this.controlRecommendation,
      opt: opt ?? this.opt,
    );
  }
}

class IrrigationDetail {
  final String? irrigationAreaName;
  final String? channelType;
  final String? physicalCondition;
  final String? waterDischargeStatus;
  final double? serviceAreaHa;
  final String? repairStatus;
  final String? actionTaken;

  IrrigationDetail({
    this.irrigationAreaName,
    this.channelType,
    this.physicalCondition,
    this.waterDischargeStatus,
    this.serviceAreaHa,
    this.repairStatus,
    this.actionTaken,
  });

  factory IrrigationDetail.fromJson(Map<String, dynamic> json) {
    return IrrigationDetail(
      irrigationAreaName: json['irrigation_area_name'] as String?,
      channelType: json['channel_type'] as String?,
      physicalCondition: json['physical_condition'] as String?,
      waterDischargeStatus: json['water_discharge_status'] as String?,
      serviceAreaHa: flexDouble(json['service_area_ha']),
      repairStatus: json['repair_status'] as String?,
      actionTaken: json['action_taken'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'irrigation_area_name': irrigationAreaName,
      'channel_type': channelType,
      'physical_condition': physicalCondition,
      'water_discharge_status': waterDischargeStatus,
      'service_area_ha': serviceAreaHa,
      'repair_status': repairStatus,
      'action_taken': actionTaken,
    };
  }

  IrrigationDetail copyWith({
    String? irrigationAreaName,
    String? channelType,
    String? physicalCondition,
    String? waterDischargeStatus,
    double? serviceAreaHa,
    String? repairStatus,
    String? actionTaken,
  }) {
    return IrrigationDetail(
      irrigationAreaName: irrigationAreaName ?? this.irrigationAreaName,
      channelType: channelType ?? this.channelType,
      physicalCondition: physicalCondition ?? this.physicalCondition,
      waterDischargeStatus: waterDischargeStatus ?? this.waterDischargeStatus,
      serviceAreaHa: serviceAreaHa ?? this.serviceAreaHa,
      repairStatus: repairStatus ?? this.repairStatus,
      actionTaken: actionTaken ?? this.actionTaken,
    );
  }
}

class FertilizerDetail {
  final String? fertilizerType;
  final String? availabilityStatus;

  FertilizerDetail({this.fertilizerType, this.availabilityStatus});

  factory FertilizerDetail.fromJson(Map<String, dynamic> json) {
    return FertilizerDetail(
      fertilizerType: json['fertilizer_type'] as String?,
      availabilityStatus: json['availability_status'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'fertilizer_type': fertilizerType,
      'availability_status': availabilityStatus,
    };
  }

  FertilizerDetail copyWith({String? fertilizerType, String? availabilityStatus}) {
    return FertilizerDetail(
      fertilizerType: fertilizerType ?? this.fertilizerType,
      availabilityStatus: availabilityStatus ?? this.availabilityStatus,
    );
  }
}

class HarvestDetail {
  final String? commodity;
  final String? variety;
  final double? harvestAreaHa;
  final double? harvestVolume;
  final String? volumeUnit;
  final double? farmerPricePerKg;
  final String? yieldType;

  HarvestDetail({
    this.commodity,
    this.variety,
    this.harvestAreaHa,
    this.harvestVolume,
    this.volumeUnit,
    this.farmerPricePerKg,
    this.yieldType,
  });

  factory HarvestDetail.fromJson(Map<String, dynamic> json) {
    return HarvestDetail(
      commodity: json['commodity'] as String?,
      variety: json['variety'] as String?,
      harvestAreaHa: flexDouble(json['harvest_area_ha']),
      harvestVolume: flexDouble(json['harvest_volume']),
      volumeUnit: json['volume_unit'] as String?,
      farmerPricePerKg: flexDouble(json['farmer_price_per_kg']),
      yieldType: json['yield_type'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'commodity': commodity,
      'variety': variety,
      'harvest_area_ha': harvestAreaHa,
      'harvest_volume': harvestVolume,
      'volume_unit': volumeUnit,
      'farmer_price_per_kg': farmerPricePerKg,
      'yield_type': yieldType,
    };
  }

  HarvestDetail copyWith({
    String? commodity,
    String? variety,
    double? harvestAreaHa,
    double? harvestVolume,
    String? volumeUnit,
    double? farmerPricePerKg,
    String? yieldType,
  }) {
    return HarvestDetail(
      commodity: commodity ?? this.commodity,
      variety: variety ?? this.variety,
      harvestAreaHa: harvestAreaHa ?? this.harvestAreaHa,
      harvestVolume: harvestVolume ?? this.harvestVolume,
      volumeUnit: volumeUnit ?? this.volumeUnit,
      farmerPricePerKg: farmerPricePerKg ?? this.farmerPricePerKg,
      yieldType: yieldType ?? this.yieldType,
    );
  }
}

class WeatherDetail {
  final String? weatherCondition;
  final double? temperatureC;
  final double? humidityPct;
  final double? rainfallMm;
  final double? windSpeedKmh;
  final String? windDirection;
  final double? impactedAreaHa;

  WeatherDetail({
    this.weatherCondition,
    this.temperatureC,
    this.humidityPct,
    this.rainfallMm,
    this.windSpeedKmh,
    this.windDirection,
    this.impactedAreaHa,
  });

  factory WeatherDetail.fromJson(Map<String, dynamic> json) {
    return WeatherDetail(
      weatherCondition: json['weather_condition'] as String?,
      temperatureC: flexDouble(json['temperature_c']),
      humidityPct: flexDouble(json['humidity_pct']),
      rainfallMm: flexDouble(json['rainfall_mm']),
      windSpeedKmh: flexDouble(json['wind_speed_kmh']),
      windDirection: json['wind_direction'] as String?,
      impactedAreaHa: flexDouble(json['impacted_area_ha']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'weather_condition': weatherCondition,
      'temperature_c': temperatureC,
      'humidity_pct': humidityPct,
      'rainfall_mm': rainfallMm,
      'wind_speed_kmh': windSpeedKmh,
      'wind_direction': windDirection,
      'impacted_area_ha': impactedAreaHa,
    };
  }

  WeatherDetail copyWith({
    String? weatherCondition,
    double? temperatureC,
    double? humidityPct,
    double? rainfallMm,
    double? windSpeedKmh,
    String? windDirection,
    double? impactedAreaHa,
  }) {
    return WeatherDetail(
      weatherCondition: weatherCondition ?? this.weatherCondition,
      temperatureC: temperatureC ?? this.temperatureC,
      humidityPct: humidityPct ?? this.humidityPct,
      rainfallMm: rainfallMm ?? this.rainfallMm,
      windSpeedKmh: windSpeedKmh ?? this.windSpeedKmh,
      windDirection: windDirection ?? this.windDirection,
      impactedAreaHa: impactedAreaHa ?? this.impactedAreaHa,
    );
  }
}

class EquipmentDetail {
  final String? equipmentCategory;
  final String? equipmentName;
  final int? unitCount;
  final String? conditionStatus;
  final String? ownershipGroup;

  EquipmentDetail({
    this.equipmentCategory,
    this.equipmentName,
    this.unitCount,
    this.conditionStatus,
    this.ownershipGroup,
  });

  factory EquipmentDetail.fromJson(Map<String, dynamic> json) {
    return EquipmentDetail(
      equipmentCategory: json['equipment_category'] as String?,
      equipmentName: json['equipment_name'] as String?,
      unitCount: flexInt(json['unit_count']),
      conditionStatus: json['condition_status'] as String?,
      ownershipGroup: json['ownership_group'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'equipment_category': equipmentCategory,
      'equipment_name': equipmentName,
      'unit_count': unitCount,
      'condition_status': conditionStatus,
      'ownership_group': ownershipGroup,
    };
  }

  EquipmentDetail copyWith({
    String? equipmentCategory,
    String? equipmentName,
    int? unitCount,
    String? conditionStatus,
    String? ownershipGroup,
  }) {
    return EquipmentDetail(
      equipmentCategory: equipmentCategory ?? this.equipmentCategory,
      equipmentName: equipmentName ?? this.equipmentName,
      unitCount: unitCount ?? this.unitCount,
      conditionStatus: conditionStatus ?? this.conditionStatus,
      ownershipGroup: ownershipGroup ?? this.ownershipGroup,
    );
  }
}

class Followup {
  final int id;
  final String actionDate;
  final String controlMethod;
  final double? controlledAreaHa;
  final String? chemicals;
  final String outcomeStatus;
  final String? notes;
  final Person? user;

  Followup({
    required this.id,
    required this.actionDate,
    required this.controlMethod,
    this.controlledAreaHa,
    this.chemicals,
    required this.outcomeStatus,
    this.notes,
    this.user,
  });

  factory Followup.fromJson(Map<String, dynamic> json) {
    return Followup(
      id: flexInt(json['id']) ?? 0,
      actionDate: json['action_date'] as String? ?? '',
      controlMethod: json['control_method'] as String? ?? '',
      controlledAreaHa: flexDouble(json['controlled_area_ha']),
      chemicals: json['chemicals_or_agents_used'] as String?,
      outcomeStatus: json['outcome_status'] as String? ?? '',
      notes: json['notes'] as String?,
      user: json['user'] is Map ? Person.fromJson(Map<String, dynamic>.from(json['user'])) : null,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'action_date': actionDate,
      'control_method': controlMethod,
      'controlled_area_ha': controlledAreaHa,
      'chemicals_or_agents_used': chemicals,
      'outcome_status': outcomeStatus,
      'notes': notes,
      'user': user?.toJson(),
    };
  }

  Followup copyWith({
    int? id,
    String? actionDate,
    String? controlMethod,
    double? controlledAreaHa,
    String? chemicals,
    String? outcomeStatus,
    String? notes,
    Person? user,
  }) {
    return Followup(
      id: id ?? this.id,
      actionDate: actionDate ?? this.actionDate,
      controlMethod: controlMethod ?? this.controlMethod,
      controlledAreaHa: controlledAreaHa ?? this.controlledAreaHa,
      chemicals: chemicals ?? this.chemicals,
      outcomeStatus: outcomeStatus ?? this.outcomeStatus,
      notes: notes ?? this.notes,
      user: user ?? this.user,
    );
  }
}

class StatusHistory {
  final int id;
  final String toStatus;
  final String? notes;
  final String? createdAt;
  final Person? actor;

  StatusHistory({
    required this.id,
    required this.toStatus,
    this.notes,
    this.createdAt,
    this.actor,
  });

  factory StatusHistory.fromJson(Map<String, dynamic> json) {
    return StatusHistory(
      id: flexInt(json['id']) ?? 0,
      toStatus: json['to_status'] as String? ?? '',
      notes: json['notes'] as String?,
      createdAt: json['created_at'] as String?,
      actor: json['actor'] is Map ? Person.fromJson(Map<String, dynamic>.from(json['actor'])) : null,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'to_status': toStatus,
      'notes': notes,
      'created_at': createdAt,
      'actor': actor?.toJson(),
    };
  }

  StatusHistory copyWith({
    int? id,
    String? toStatus,
    String? notes,
    String? createdAt,
    Person? actor,
  }) {
    return StatusHistory(
      id: id ?? this.id,
      toStatus: toStatus ?? this.toStatus,
      notes: notes ?? this.notes,
      createdAt: createdAt ?? this.createdAt,
      actor: actor ?? this.actor,
    );
  }
}

class Report {
  final int id;
  final String? clientUuid;
  final int? userId;
  final Person? user;
  final String? reportNumber;
  final String reportType;
  final String status;
  final String? reportDate;
  final String? eventDate;
  final String? commodity;
  final int districtId;
  final int? villageId;
  final int? slsId;
  final String? locationName;
  final String? addressDetail;
  final double? latitude;
  final double? longitude;
  final bool isCoordinateMismatch;
  final String? notes;
  final String? verificationNotes;
  final District? district;
  final Village? village;
  final Sls? sls;
  final PestDetail? pestDetail;
  final IrrigationDetail? irrigationDetail;
  final FertilizerDetail? fertilizerDetail;
  final HarvestDetail? harvestDetail;
  final WeatherDetail? weatherDetail;
  final EquipmentDetail? equipmentDetail;
  final List<ReportPhoto> photos;
  final List<StatusHistory> statusHistories;
  final List<Followup> followups;
  final String institution;

  Report({
    required this.id,
    this.clientUuid,
    this.userId,
    this.user,
    this.reportNumber,
    required this.reportType,
    required this.status,
    this.reportDate,
    this.eventDate,
    this.commodity,
    required this.districtId,
    this.villageId,
    this.slsId,
    this.locationName,
    this.addressDetail,
    this.latitude,
    this.longitude,
    this.isCoordinateMismatch = false,
    this.notes,
    this.verificationNotes,
    this.district,
    this.village,
    this.sls,
    this.pestDetail,
    this.irrigationDetail,
    this.fertilizerDetail,
    this.harvestDetail,
    this.weatherDetail,
    this.equipmentDetail,
    List<ReportPhoto>? photos,
    List<StatusHistory>? statusHistories,
    List<Followup>? followups,
    this.institution = 'bps',
  })  : photos = photos ?? const [],
        statusHistories = statusHistories ?? const [],
        followups = followups ?? const [];

  bool get isEditable => status == 'Draf' || status == 'Ditolak';

  bool isOwnedBy(User user) => userId == user.id;

  bool canBeVerifiedBy(User user) => user.canVerify && status == 'Submitted' && !isOwnedBy(user);

  factory Report.fromJson(Map<String, dynamic> json) {
    return Report(
      id: flexInt(json['id']) ?? 0,
      clientUuid: json['client_uuid'] as String?,
      userId: flexInt(json['user_id']),
      user: json['user'] is Map ? Person.fromJson(Map<String, dynamic>.from(json['user'])) : null,
      reportNumber: json['report_number'] as String?,
      reportType: json['report_type'] as String? ?? '',
      status: json['status'] as String? ?? '',
      reportDate: json['report_date'] as String?,
      eventDate: json['event_date'] as String?,
      commodity: json['commodity'] as String?,
      districtId: flexInt(json['district_id']) ?? 0,
      villageId: flexInt(json['village_id']),
      slsId: flexInt(json['sls_id']),
      locationName: json['location_name'] as String?,
      addressDetail: json['address_detail'] as String?,
      latitude: flexDouble(json['latitude']),
      longitude: flexDouble(json['longitude']),
      isCoordinateMismatch: json['is_coordinate_mismatch'] as bool? ?? false,
      notes: json['notes'] as String?,
      verificationNotes: json['verification_notes'] as String?,
      district: json['district'] is Map ? District.fromJson(Map<String, dynamic>.from(json['district'])) : null,
      village: json['village'] is Map ? Village.fromJson(Map<String, dynamic>.from(json['village'])) : null,
      sls: json['sls'] is Map ? Sls.fromJson(Map<String, dynamic>.from(json['sls'])) : null,
      pestDetail: json['pest_detail'] is Map ? PestDetail.fromJson(Map<String, dynamic>.from(json['pest_detail'])) : null,
      irrigationDetail: json['irrigation_detail'] is Map
          ? IrrigationDetail.fromJson(Map<String, dynamic>.from(json['irrigation_detail']))
          : null,
      fertilizerDetail: json['fertilizer_detail'] is Map
          ? FertilizerDetail.fromJson(Map<String, dynamic>.from(json['fertilizer_detail']))
          : null,
      harvestDetail: json['harvest_detail'] is Map
          ? HarvestDetail.fromJson(Map<String, dynamic>.from(json['harvest_detail']))
          : null,
      weatherDetail: json['weather_detail'] is Map
          ? WeatherDetail.fromJson(Map<String, dynamic>.from(json['weather_detail']))
          : null,
      equipmentDetail: json['equipment_detail'] is Map
          ? EquipmentDetail.fromJson(Map<String, dynamic>.from(json['equipment_detail']))
          : null,
      photos: (json['photos'] as List<dynamic>?)
          ?.map((e) => ReportPhoto.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList() ?? const [],
      statusHistories: (json['status_histories'] as List<dynamic>?)
          ?.map((e) => StatusHistory.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList() ?? const [],
      followups: (json['followups'] as List<dynamic>?)
          ?.map((e) => Followup.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList() ?? const [],
      institution: json['institution'] as String? ?? 'bps',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'client_uuid': clientUuid,
      'user_id': userId,
      'user': user?.toJson(),
      'report_number': reportNumber,
      'report_type': reportType,
      'status': status,
      'report_date': reportDate,
      'event_date': eventDate,
      'commodity': commodity,
      'district_id': districtId,
      'village_id': villageId,
      'sls_id': slsId,
      'location_name': locationName,
      'address_detail': addressDetail,
      'latitude': latitude,
      'longitude': longitude,
      'is_coordinate_mismatch': isCoordinateMismatch,
      'notes': notes,
      'verification_notes': verificationNotes,
      'district': district?.toJson(),
      'village': village?.toJson(),
      'sls': sls?.toJson(),
      'pest_detail': pestDetail?.toJson(),
      'irrigation_detail': irrigationDetail?.toJson(),
      'fertilizer_detail': fertilizerDetail?.toJson(),
      'harvest_detail': harvestDetail?.toJson(),
      'weather_detail': weatherDetail?.toJson(),
      'equipment_detail': equipmentDetail?.toJson(),
      'photos': photos.map((e) => e.toJson()).toList(),
      'status_histories': statusHistories.map((e) => e.toJson()).toList(),
      'followups': followups.map((e) => e.toJson()).toList(),
      'institution': institution,
    };
  }

  Report copyWith({
    int? id,
    String? clientUuid,
    int? userId,
    Person? user,
    String? reportNumber,
    String? reportType,
    String? status,
    String? reportDate,
    String? eventDate,
    String? commodity,
    int? districtId,
    int? villageId,
    int? slsId,
    String? locationName,
    String? addressDetail,
    double? latitude,
    double? longitude,
    bool? isCoordinateMismatch,
    String? notes,
    String? verificationNotes,
    District? district,
    Village? village,
    Sls? sls,
    PestDetail? pestDetail,
    IrrigationDetail? irrigationDetail,
    FertilizerDetail? fertilizerDetail,
    HarvestDetail? harvestDetail,
    WeatherDetail? weatherDetail,
    EquipmentDetail? equipmentDetail,
    List<ReportPhoto>? photos,
    List<StatusHistory>? statusHistories,
    List<Followup>? followups,
    String? institution,
  }) {
    return Report(
      id: id ?? this.id,
      clientUuid: clientUuid ?? this.clientUuid,
      userId: userId ?? this.userId,
      user: user ?? this.user,
      reportNumber: reportNumber ?? this.reportNumber,
      reportType: reportType ?? this.reportType,
      status: status ?? this.status,
      reportDate: reportDate ?? this.reportDate,
      eventDate: eventDate ?? this.eventDate,
      commodity: commodity ?? this.commodity,
      districtId: districtId ?? this.districtId,
      villageId: villageId ?? this.villageId,
      slsId: slsId ?? this.slsId,
      locationName: locationName ?? this.locationName,
      addressDetail: addressDetail ?? this.addressDetail,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
      isCoordinateMismatch: isCoordinateMismatch ?? this.isCoordinateMismatch,
      notes: notes ?? this.notes,
      verificationNotes: verificationNotes ?? this.verificationNotes,
      district: district ?? this.district,
      village: village ?? this.village,
      sls: sls ?? this.sls,
      pestDetail: pestDetail ?? this.pestDetail,
      irrigationDetail: irrigationDetail ?? this.irrigationDetail,
      fertilizerDetail: fertilizerDetail ?? this.fertilizerDetail,
      harvestDetail: harvestDetail ?? this.harvestDetail,
      weatherDetail: weatherDetail ?? this.weatherDetail,
      equipmentDetail: equipmentDetail ?? this.equipmentDetail,
      photos: photos ?? this.photos,
      statusHistories: statusHistories ?? this.statusHistories,
      followups: followups ?? this.followups,
      institution: institution ?? this.institution,
    );
  }
}

class ReportMetrics {
  final int total;
  final int submitted;
  final int diverifikasi;
  final int ditolak;
  final int draf;

  ReportMetrics({
    this.total = 0,
    this.submitted = 0,
    this.diverifikasi = 0,
    this.ditolak = 0,
    this.draf = 0,
  });

  factory ReportMetrics.fromJson(Map<String, dynamic> json) {
    return ReportMetrics(
      total: flexInt(json['total']) ?? 0,
      submitted: flexInt(json['submitted']) ?? 0,
      diverifikasi: flexInt(json['diverifikasi']) ?? 0,
      ditolak: flexInt(json['ditolak']) ?? 0,
      draf: flexInt(json['draf']) ?? 0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'total': total,
      'submitted': submitted,
      'diverifikasi': diverifikasi,
      'ditolak': ditolak,
      'draf': draf,
    };
  }

  ReportMetrics copyWith({
    int? total,
    int? submitted,
    int? diverifikasi,
    int? ditolak,
    int? draf,
  }) {
    return ReportMetrics(
      total: total ?? this.total,
      submitted: submitted ?? this.submitted,
      diverifikasi: diverifikasi ?? this.diverifikasi,
      ditolak: ditolak ?? this.ditolak,
      draf: draf ?? this.draf,
    );
  }
}

class PageMeta {
  final int currentPage;
  final int lastPage;
  final int total;

  PageMeta({this.currentPage = 1, this.lastPage = 1, this.total = 0});

  factory PageMeta.fromJson(Map<String, dynamic> json) {
    return PageMeta(
      currentPage: flexInt(json['current_page']) ?? 1,
      lastPage: flexInt(json['last_page']) ?? 1,
      total: flexInt(json['total']) ?? 0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'current_page': currentPage,
      'last_page': lastPage,
      'total': total,
    };
  }

  PageMeta copyWith({int? currentPage, int? lastPage, int? total}) {
    return PageMeta(
      currentPage: currentPage ?? this.currentPage,
      lastPage: lastPage ?? this.lastPage,
      total: total ?? this.total,
    );
  }
}

class Paginated<T> {
  final List<T> data;
  final PageMeta meta;

  Paginated({required this.data, required this.meta});
}

class AppNotification {
  final int id;
  final String type;
  final String title;
  final String? body;
  final int? reportId;
  final String? readAt;
  final String? createdAt;

  AppNotification({
    required this.id,
    this.type = '',
    required this.title,
    this.body,
    this.reportId,
    this.readAt,
    this.createdAt,
  });

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    return AppNotification(
      id: flexInt(json['id']) ?? 0,
      type: json['type'] as String? ?? '',
      title: json['title'] as String? ?? '',
      body: json['body'] as String?,
      reportId: flexInt(json['report_id']),
      readAt: json['read_at'] as String?,
      createdAt: json['created_at'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'type': type,
      'title': title,
      'body': body,
      'report_id': reportId,
      'read_at': readAt,
      'created_at': createdAt,
    };
  }

  AppNotification copyWith({
    int? id,
    String? type,
    String? title,
    String? body,
    int? reportId,
    String? readAt,
    String? createdAt,
  }) {
    return AppNotification(
      id: id ?? this.id,
      type: type ?? this.type,
      title: title ?? this.title,
      body: body ?? this.body,
      reportId: reportId ?? this.reportId,
      readAt: readAt ?? this.readAt,
      createdAt: createdAt ?? this.createdAt,
    );
  }
}

class NotificationList {
  final List<AppNotification> data;
  final int unreadCount;

  NotificationList({required this.data, this.unreadCount = 0});

  factory NotificationList.fromJson(Map<String, dynamic> json) {
    return NotificationList(
      data: (json['data'] as List<dynamic>?)
          ?.map((e) => AppNotification.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList() ?? const [],
      unreadCount: flexInt(json['unread_count']) ?? 0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'data': data.map((e) => e.toJson()).toList(),
      'unread_count': unreadCount,
    };
  }

  NotificationList copyWith({List<AppNotification>? data, int? unreadCount}) {
    return NotificationList(
      data: data ?? this.data,
      unreadCount: unreadCount ?? this.unreadCount,
    );
  }
}

class LoginResponse {
  final String token;
  final User user;

  LoginResponse({required this.token, required this.user});

  factory LoginResponse.fromJson(Map<String, dynamic> json) {
    return LoginResponse(
      token: json['token'] as String? ?? '',
      user: User.fromJson(Map<String, dynamic>.from(json['user'] as Map)),
    );
  }

  Map<String, dynamic> toJson() {
    return {'token': token, 'user': user.toJson()};
  }

  LoginResponse copyWith({String? token, User? user}) {
    return LoginResponse(token: token ?? this.token, user: user ?? this.user);
  }
}

enum OutboxStatus { queued, failed }

enum OutboxActionType {
  createReport,
  updateReport,
  submitReport,
  deleteReport,
  verifyReport,
  rejectReport,
  addFollowup,
  createOptProposal,
  readNotification,
  readAllNotifications,
}

class OutboxPhoto {
  final String? id;
  final String name;
  final Uint8List bytes;

  OutboxPhoto({this.id, required this.name, required this.bytes});

  factory OutboxPhoto.fromJson(Map<String, dynamic> json) {
    return OutboxPhoto(
      id: json['id'] as String?,
      name: json['name'] as String? ?? '',
      bytes: base64Decode(json['bytes'] as String? ?? ''),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'bytes': base64Encode(bytes),
    };
  }

  OutboxPhoto copyWith({String? id, String? name, Uint8List? bytes}) {
    return OutboxPhoto(
      id: id ?? this.id,
      name: name ?? this.name,
      bytes: bytes ?? this.bytes,
    );
  }
}

class OutboxItem {
  final String id;
  final int ownerId;
  final OutboxActionType actionType;
  final Map<String, dynamic> payload;
  final List<OutboxPhoto> photos;
  final OutboxStatus status;
  final String? lastError;
  final int attempts;
  final int createdAt;

  OutboxItem({
    required this.id,
    required this.ownerId,
    this.actionType = OutboxActionType.createReport,
    required this.payload,
    List<OutboxPhoto>? photos,
    this.status = OutboxStatus.queued,
    this.lastError,
    this.attempts = 0,
    required this.createdAt,
  }) : photos = photos ?? const [];

  OutboxItem copyWith({
    String? id,
    int? ownerId,
    OutboxActionType? actionType,
    Map<String, dynamic>? payload,
    List<OutboxPhoto>? photos,
    OutboxStatus? status,
    String? lastError,
    int? attempts,
    int? createdAt,
  }) {
    return OutboxItem(
      id: id ?? this.id,
      ownerId: ownerId ?? this.ownerId,
      actionType: actionType ?? this.actionType,
      payload: payload ?? this.payload,
      photos: photos ?? this.photos,
      status: status ?? this.status,
      lastError: lastError ?? this.lastError,
      attempts: attempts ?? this.attempts,
      createdAt: createdAt ?? this.createdAt,
    );
  }

  factory OutboxItem.fromJson(Map<String, dynamic> json) {
    return OutboxItem(
      id: json['id'] as String? ?? '',
      ownerId: flexInt(json['ownerId']) ?? 0,
      actionType: OutboxActionType.values.firstWhere(
        (e) => e.name == (json['action_type'] as String?),
        orElse: () => OutboxActionType.createReport,
      ),
      payload: (json['payload'] as Map?)?.cast<String, dynamic>() ?? const {},
      photos: (json['photos'] as List<dynamic>?)
          ?.map((e) => OutboxPhoto.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList() ?? const [],
      status: OutboxStatus.values.firstWhere(
        (e) => e.name == (json['status'] as String?),
        orElse: () => OutboxStatus.queued,
      ),
      lastError: json['last_error'] as String?,
      attempts: flexInt(json['attempts']) ?? 0,
      createdAt: flexInt(json['created_at']) ?? 0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'ownerId': ownerId,
      'action_type': actionType.name,
      'payload': payload,
      'photos': photos.map((e) => e.toJson()).toList(),
      'status': status.name,
      'last_error': lastError,
      'attempts': attempts,
      'created_at': createdAt,
    };
  }
}
